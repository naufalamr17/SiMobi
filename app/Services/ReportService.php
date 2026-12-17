<?php

namespace App\Services;

use App\Models\User;
use App\Policies\CompanyPolicy;
use App\Repositories\Directory;
use App\Repositories\Reports;
use App\Repositories\WorkQueue;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportService
{
    public const CATEGORIES = ['PerDin', 'Visitor', 'Onboarding', 'Cuti/Onsite', 'Mutasi', 'Terminate'];

    public function __construct(private Directory $directory, private CompanyPolicy $policy, private Reports $reports, private WorkQueue $queue) {}

    public function budget(User $user, int $id, array $data): void
    {
        $this->directory->transaction(function () use ($user, $id, $data): void {
            $company = $this->policy->require($user, $id, 'maintain');
            abort_unless($this->policy->allows($company, 'reports') && in_array('*', $company->branches, true), 403);
            $this->directory->company($id);
            $key = $this->directory->save('budgets', $data + ['company_id' => $id, 'user_id' => $user->id]);
            $this->directory->audit($id, $user, 'budget.version', compact('key', 'data'));
        });
    }

    public function summary(User $user, int $id, array $filters): array
    {
        $company = $this->policy->require($user, $id, 'reports');
        $period = $filters['period'] ?? now($company->timezone)->format('Y-m');
        $year = (int) substr($period, 0, 4);
        $records = $this->reports->rows($company, $year);
        $totals = [];
        foreach ($records as $row) {
            $person = json_decode($row->snapshot, true)['person'];
            $category = in_array($person['type'] ?? null, ['Guest', 'Vendor'], true) ? 'Visitor' : (in_array($row->reason, ['Cuti Roster', 'Onsite'], true) ? 'Cuti/Onsite' : $row->reason);
            $month = substr($row->departure, 0, 7);
            $key = $month.' '.$category;
            $totals[$key] ??= ['flight' => 0, 'rail' => 0, 'issued' => 0, 'canceled' => 0, 'missing' => 0, 'actual' => 0, 'hotel' => 0, 'hotel_actual' => 0];
            if (in_array($row->status, ['rejected', 'replaced'], true)) {
                $totals[$key]['canceled']++;

                continue;
            }
            if ($row->type === 'FPD' && ($person['lodging'] ?? null) === 'Hotel') {
                $totals[$key]['hotel'] += $person['hotel_price'];
            }
            if (in_array($row->type, ['Flight', 'Rail'], true)) {
                $totals[$key][strtolower($row->type)]++;
                if ($row->ticket) {
                    $totals[$key]['issued']++;
                    $totals[$key]['missing'] += (int) is_null($row->actual_price);
                }
            }
            $totals[$key]['actual'] += $row->actual_price ?? 0;
            $totals[$key]['hotel_actual'] += json_decode($row->actual ?? '{}', true)['hotel'] ?? 0;
        }
        $budgets = in_array('*', $company->branches, true) ? $this->reports->budgets($id, $year) : collect();
        foreach ($budgets->unique(fn (object $row) => $row->period.' '.$row->category) as $row) {
            if (! $row->void) {
                $totals[$row->period.' '.$row->category]['budget'] = $row->amount;
                $totals[$row->period.' '.$row->category]['count'] = $row->count;
            }
        }
        ksort($totals);
        $staff = $this->directory->employees($company)->where('active', true)->selectRaw('branch, count(*) as total')->groupBy('branch')->get();

        return compact('company', 'period', 'year', 'records', 'totals', 'staff', 'budgets');
    }

    public function export(User $user, array $filters, bool $tasks): StreamedResponse
    {
        $companies = $this->directory->memberships($user)->filter(fn (object $company) => $this->policy->allows($company, 'export'));
        if (isset($filters['company'])) {
            $companies = $companies->only($filters['company']);
        }
        abort_if($companies->isEmpty() || ($companies->count() > 1 && ! $companies->every(fn (object $company) => $this->policy->allows($company, 'combined'))), 403);
        $rows = $this->queue->filtered($this->queue->visible($user, $companies, $tasks), $filters)->get();
        $data = $rows->map(fn (object $row) => [$companies[$row->company_id]->code, $row->id, $row->type, $row->reason, $row->traveler, $row->nik, $row->departure, $row->status, $row->amount, $row->actual_price]);
        foreach ($companies as $company) {
            $this->directory->audit($company->id, $user, 'records.export', $filters);
        }

        return $this->spreadsheet(['Company', 'ID', 'Type', 'Reason', 'Traveler', 'NIK', 'Departure', 'Status', 'Requested', 'Actual'], $data, 'Travel');
    }

    public function spreadsheet(array $headings, Collection $rows, string $name): StreamedResponse
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->fromArray($headings);
        foreach ($rows->values() as $index => $row) {
            foreach (array_values($row) as $column => $value) {
                if ($value !== null) {
                    $sheet->setCellValueExplicit([$column + 1, $index + 2], $value, is_int($value) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
                }
            }
        }
        $sheet->freezePane('A2');
        foreach ($sheet->getColumnIterator() as $column) {
            $sheet->getColumnDimension($column->getColumnIndex())->setAutoSize(true);
        }

        return response()->streamDownload(fn () => (new Xlsx($book))->save('php://output'),$name.'.xlsx');
    }
}
