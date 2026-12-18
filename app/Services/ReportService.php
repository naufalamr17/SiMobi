<?php

namespace App\Services;

use App\Models\User;
use App\Policies\CompanyPolicy;
use App\Repositories\Directory;
use App\Repositories\Reports;
use App\Repositories\Roster;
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

    public function budget(User $user, string $id, array $data): void
    {
        $this->directory->transaction(function () use ($user, $id, $data): void {
            $company = $this->policy->require($user, $id, 'maintain');
            abort_unless($this->policy->allows($company, 'reports') && in_array('*', $company->branches, true), 403);
            $this->directory->company($id);
            $key = $this->directory->save('budgets', $data + ['company_id' => $id, 'user_id' => $user->id]);
            $this->directory->audit($id, $user, 'budget.version', compact('key', 'data'));
        });
    }

    public function dashboard(User $user, string $id, array $filters): array
    {
        $company = $this->policy->require($user, $id, 'reports');
        $eligible = $this->directory->memberships($user)->filter(fn (object $scope): bool => $this->policy->allows($scope, 'reports') && $this->policy->allows($scope, 'combined'));
        $period = $filters['period'] ?? now($company->timezone)->format('Y-m');
        $combined = (bool) ($filters['combined'] ?? false);
        $canCombine = $eligible->has($id) && $eligible->count() > 1;
        abort_if($combined && ! $canCombine, 403);
        $scopes = $combined ? $eligible : collect([$company]);
        $canExport = $scopes->every(fn (object $scope): bool => $this->policy->allows($scope, 'export'));
        $sections = $scopes->map(fn (object $scope): array => $this->summary($user, $scope->id, ['period' => $period]));

        return compact('company', 'period', 'combined', 'canCombine', 'canExport', 'sections');
    }

    public function financialExport(User $user, string $id, array $filters): StreamedResponse
    {
        $dashboard = $this->dashboard($user, $id, $filters);
        abort_unless($dashboard['canExport'], 403);
        $rows = collect();
        foreach ($dashboard['sections'] as $section) {
            $scope = $section['company'];
            foreach ($section['totals'] as $label => $values) {
                [$month,$category] = explode(' ', $label, 2);
                $metrics = self::metrics($values);
                if (! in_array('*', $scope->branches, true)) {
                    $metrics['budget'] = $metrics['count'] = null;
                }
                $rows->push([$scope->code, $month, $category, ...array_values($metrics), implode(', ', array_keys($values['ids'] ?? []))]);
            }
            $this->directory->audit($scope->id, $user, 'financial.export', $filters);
        }

        return $this->spreadsheet(['Company', 'Month', 'Category', ...array_values(self::HEADINGS), 'Record IDs'], $rows, 'Finance-'.$dashboard['period']);
    }

    public const HEADINGS = ['flight' => 'Flights', 'flight_issued' => 'Flights issued', 'flight_canceled' => 'Flights canceled', 'rail' => 'Rail', 'rail_issued' => 'Rail issued', 'rail_canceled' => 'Rail canceled', 'missing' => 'Missing prices', 'hotel' => 'Hotel plan', 'hotel_actual' => 'Hotel actual', 'count' => 'Plan count', 'budget' => 'Budget', 'actual' => 'Actual'];

    public static function metrics(array $row): array
    {
        return array_replace(array_fill_keys(array_keys(self::HEADINGS), 0), array_intersect_key($row, self::HEADINGS));
    }

    public function summary(User $user, string $id, array $filters): array
    {
        $company = $this->policy->require($user, $id, 'reports');
        $today = now($company->timezone)->toDateString();
        $period = $filters['period'] ?? substr($today, 0, 7);
        $year = (int) substr($period, 0, 4);
        $records = $this->reports->rows($company, $year);
        $totals = [];
        $months = [];
        foreach (range(1, 12) as $number) {
            $months[sprintf('%04d-%02d', $year, $number)] = [];
        }
        foreach ($records as $row) {
            $person = json_decode($row->snapshot, true)['person'];
            $category = in_array($person['type'] ?? null, ['Guest', 'Vendor'], true) ? 'Visitor' : (in_array($row->reason, ['Cuti Roster', 'Onsite'], true) ? 'Cuti/Onsite' : $row->reason);
            $month = substr($row->departure, 0, 7);
            $key = $month.' '.$category;
            $canceled = in_array($row->status, ['rejected', 'replaced'], true);
            if (isset($months[$month])) {
                $totals[$key] ??= self::metrics([]);
                $totals[$key]['ids'][$row->id] = true;
                if (! $canceled && $row->type === 'FPD' && ($person['lodging'] ?? null) === 'Hotel') {
                    $totals[$key]['hotel'] += $person['hotel_price'];
                }
                if (in_array($row->type, ['Flight', 'Rail'], true)) {
                    $mode = strtolower($row->type);
                    if ($canceled) {
                        $totals[$key][$mode.'_canceled']++;
                    } else {
                        $totals[$key][$mode]++;
                        if ($row->ticket) {
                            $totals[$key][$mode.'_issued']++;
                            $totals[$key]['missing'] += (int) is_null($row->actual_price);
                        }
                    }
                }
            }
            if ($canceled || $row->actual_price === null) {
                continue;
            }
            $actual = json_decode($row->actual ?? '{}', true);
            $date = substr($actual['depart'] ?? $actual['start'] ?? $row->departure, 0, 10);
            $recognized = substr($date, 0, 7);
            if (! isset($months[$recognized])) {
                continue;
            }
            $key = $recognized.' '.$category;
            $totals[$key] ??= self::metrics([]);
            $totals[$key]['actual'] += $row->actual_price;
            $totals[$key]['hotel_actual'] += $actual['hotel'] ?? 0;
            $totals[$key]['ids'][$row->id] = true;
            if ($date <= $today) {
                $totals[$key]['posted'] = ($totals[$key]['posted'] ?? 0) + $row->actual_price;
            }
        }
        $budgets = in_array('*', $company->branches, true) ? $this->reports->budgets($id, $year) : collect();
        foreach ($budgets->unique(fn (object $row) => $row->period.' '.$row->category) as $row) {
            if (! $row->void) {
                $key = $row->period.' '.$row->category;
                $totals[$key] ??= self::metrics([]);
                $totals[$key]['budget'] = $row->amount;
                $totals[$key]['count'] = $row->count;
            }
        }
        ksort($totals);
        $quarter = (int) ceil((int) substr($period, 5) / 3);
        $windows = ['Month' => [], 'Q'.$quarter => [], 'Full year' => [], 'Year to month' => []];
        $shares = [];
        foreach ($totals as $key => $values) {
            [$month,$category] = explode(' ', $key, 2);
            $months[$month][$category] = $values;
            foreach (['Month' => $month === $period, 'Q'.$quarter => (int) ceil((int) substr($month, 5) / 3) === $quarter, 'Full year' => true, 'Year to month' => $month <= $period] as $label => $include) {
                if ($include) {
                    $windows[$label][] = $values;
                }
            }
            if ($month <= $period) {
                $shares[$category] ??= ['month' => 0, 'year' => 0];
                $shares[$category]['year'] += $values['posted'] ?? 0;
                if ($month === $period) {
                    $shares[$category]['month'] += $values['posted'] ?? 0;
                }
            }
        }
        $staff = $this->directory->employees($company)->where('active', true)->selectRaw('branch, count(*) as total')->groupBy('branch')->get();
        $plans = app(Roster::class)->plans($company, $period)->get(['total', 'document_id']);

        return compact('company', 'today', 'period', 'year', 'records', 'totals', 'staff', 'budgets', 'plans', 'months', 'windows', 'shares');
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

        return response()->streamDownload(fn () => (new Xlsx($book))->save('php://output'), $name.'.xlsx');
    }
}
