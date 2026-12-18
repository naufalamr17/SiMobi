<?php

namespace App\Services;

use App\Models\User;
use App\Policies\CompanyPolicy;
use App\Repositories\Directory;
use App\Repositories\Roster;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Exception;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RosterService
{
    public function __construct(private Directory $directory, private CompanyPolicy $policy, private Roster $roster) {}

    public function index(User $user, string $id, array $data): array
    {
        $company = $this->policy->require($user, $id, 'maintain');
        $period = $data['period'] ?? now($company->timezone)->format('Y-m');
        $plans = $this->roster->plans($company, $period)->orderBy('start_date')->get();
        $actuals = $this->roster->actuals($company, $period)->orderBy('d.departure')->orderBy('d.id')->get()->keyBy('id');
        $costs = $this->roster->costs($actuals->keys()->all())->get()->groupBy('roster_id');
        $tickets = $this->roster->tickets($company)->whereIn('d.trip_id', $actuals->pluck('trip_id'))->orderBy('d.departure')->get()->groupBy(fn (object $ticket) => $ticket->trip_id.'-'.$ticket->participant);
        $linked = $this->roster->tickets($company)->whereIn('d.id', $costs->flatten()->pluck('ticket_id')->filter())->get()->keyBy('id');
        $available = $this->roster->availableOnsite($company)->whereIn('d.nik', $actuals->pluck('nik'))->orderBy('d.departure')->get()->groupBy('nik');
        foreach ($actuals as $actual) {
            $legs = $tickets->get($actual->trip_id.'-'.$actual->participant, collect());
            $entries = $costs->get($actual->id, collect())->keyBy('direction');
            $actual->travel = [];
            foreach (['Roster', 'Onsite'] as $direction) {
                $entry = $entries->get($direction);
                $group = $legs->filter(fn (object $leg): bool => (bool) $leg->is_return === ($direction === 'Onsite'));
                if ($group->isEmpty() && $entry?->ticket_id && $linked->has($entry->ticket_id)) {
                    $group->push($linked[$entry->ticket_id]);
                }
                $known = $group->isNotEmpty() && $group->whereNull('actual_price')->isEmpty();
                $manual = ! $known && $entry?->amount !== null && $group->whereNotNull('actual_price')->isEmpty();
                $actual->travel[$direction] = [
                    'date' => $group->pluck('departure')->unique()->implode(', ') ?: $entry?->departure,
                    'amount' => $known ? $group->sum('actual_price') : ($manual ? $entry->amount : null),
                    'source' => $known ? 'Ticket' : ($manual ? 'Manual' : 'Missing'),
                    'references' => $group->pluck('id')->implode(', '),
                    'manualAllowed' => ! $known && $group->whereNotNull('actual_price')->isEmpty(),
                ];
            }
            $actual->options = $actual->travel['Onsite']['references'] ? collect() : $available->get($actual->nik, collect())->whereStrict('branch', $actual->branch);
        }
        $unmatched = $actuals->except($plans->pluck('document_id')->filter()->all());
        foreach ($plans as $plan) {
            $plan->candidates = $plan->document_id ? $actuals->only($plan->document_id) : $unmatched->whereStrict('nik', $plan->nik)->whereStrict('branch', $plan->branch);
        }

        $canOverride = $this->policy->allows($company, 'override');
        $canExport = $this->policy->allows($company, 'export');

        return compact('company', 'period', 'plans', 'unmatched', 'canOverride', 'canExport');
    }

    public function export(User $user, string $id, array $data, ReportService $reports): StreamedResponse
    {
        $this->policy->require($user, $id, 'export');
        ['company' => $company,'period' => $period,'plans' => $plans,'unmatched' => $unmatched] = $this->index($user, $id, $data);
        $rows = collect();
        $row = function (?object $plan, ?object $actual, string $status) use ($company): array {
            $outbound = $actual->travel['Roster'] ?? [];
            $return = $actual->travel['Onsite'] ?? [];

            return [$company->code, $status, $plan->nik ?? $actual->nik, $plan->name ?? $actual->traveler, $plan?->start_date, $plan?->end_date, $plan?->total,
                $actual?->id, $actual?->submitted_at, $actual?->departure, $actual?->amount,
                $outbound['date'] ?? null, $outbound['amount'] ?? null, $outbound['source'] ?? null, $outbound['references'] ?? null,
                $return['date'] ?? null, $return['amount'] ?? null, $return['source'] ?? null, $return['references'] ?? null];
        };
        foreach ($plans as $plan) {
            $status = $plan->document_id ? 'Matched' : match ($plan->candidates->count()) {
                0 => 'Plan only',1 => 'Review match',default => 'Ambiguous'
            };
            $rows->push($row($plan, $plan->document_id ? $plan->candidates->first() : null, $status));
        }
        foreach ($unmatched as $actual) {
            $rows->push($row(null, $actual, 'Actual only'));
        }
        $this->directory->audit($id, $user, 'roster.export', compact('period'));

        return $reports->spreadsheet(['Company', 'Status', 'NIK', 'Name', 'Plan start', 'Plan end', 'Plan IDR', 'Leave ID', 'Transaction', 'Leave start', 'Allowance IDR', 'Roster travel', 'Roster IDR', 'Roster source', 'Roster tickets', 'Onsite travel', 'Onsite IDR', 'Onsite source', 'Onsite tickets'], $rows, "Roster-$company->code-$period");
    }

    public function preview(User $user, string $id, array $data): array
    {
        $company = $this->policy->require($user, $id, 'maintain');
        $period = $data['period'];
        try {
            $book = IOFactory::load($data['file']->getRealPath(), 0, ['Xls', 'Xlsx']);
            $sheet = $book->getActiveSheet();
            if ($sheet->getHighestDataRow() > 10001) {
                throw ValidationException::withMessages(['file' => 'Split the file into batches of 10,000 rows or fewer.']);
            }
            $rows = $sheet->rangeToArray('A1:H'.$sheet->getHighestDataRow(), null, false, false);
        } catch (Exception $exception) {
            throw ValidationException::withMessages(['file' => 'Could not read this workbook.']);
        }
        $headers = array_map(fn ($value) => Str::snake(strtolower(trim((string) $value))), array_shift($rows));
        if ($headers !== ['nik', 'nama_karyawan', 'divisi', 'jabatan', 'poh', 'start_date', 'end_date', 'total']) {
            throw ValidationException::withMessages(['file' => 'Expected nik, nama_karyawan, divisi, jabatan, poh, start_date, end_date, total.']);
        }
        $employees = $this->directory->employees($company)->get()->keyBy('nik');
        $known = $this->roster->plans($company, $period)->pluck('fingerprint')->flip()->all();
        $valid = [];
        $messages = [];
        foreach ($rows as $index => $row) {
            $line = $index + 2;
            if (! array_filter($row)) {
                continue;
            }
            $nik = trim((string) $sheet->getCell('A'.$line)->getFormattedValue());
            $employee = $employees->get($nik);
            foreach ([5, 6] as $column) {
                if (is_numeric($row[$column]) && $row[$column] > 0 && $row[$column] < 2958466) {
                    $row[$column] = Date::excelToDateTimeObject($row[$column])->format('Y-m-d');
                }
            }
            $entry = ['nik' => $nik, 'name' => $row[1], 'start_date' => $row[5], 'end_date' => $row[6], 'total' => $row[7]];
            $validation = Validator::make($entry, [
                'name' => 'required|string|max:200', 'start_date' => ['required', 'date_format:Y-m-d', 'starts_with:'.$period.'-'],
                'end_date' => 'required|date_format:Y-m-d|after_or_equal:start_date', 'total' => 'required|integer|min:0|max:999999999999',
            ]);
            if (! $employee || $validation->fails()) {
                $messages[] = "Row $line · ".($employee ? $validation->errors()->first() : 'Unknown NIK in this branch.');

                continue;
            }
            $fingerprint = hash('sha256', json_encode([$nik, $row[5], $row[6]]));
            if (isset($known[$fingerprint])) {
                $messages[] = "Row $line · Duplicate period.";

                continue;
            }
            $known[$fingerprint] = true;
            $valid[] = $entry + ['company_id' => $id, 'branch' => $employee->branch, 'period' => $period, 'fingerprint' => $fingerprint, 'source' => json_encode($row)];
        }
        $batch = Str::uuid()->toString();
        Cache::put("roster:$user->id:$id:$period:$batch", $valid, now()->addMinutes(20));

        return compact('batch', 'valid', 'messages');
    }

    public function save(User $user, string $id, array $data): string
    {
        return $this->directory->transaction(function () use ($user, $id, $data): string {
            $this->directory->company($id);
            $company = $this->policy->require($user, $id, 'maintain');
            $period = $data['period'];
            $plans = $this->roster->plans($company, $period, isset($data['batch']));
            if (isset($data['batch'])) {
                $rows = Cache::get("roster:$user->id:$id:$period:".$data['batch']);
                abort_unless(is_array($rows), 409);
                $added = 0;
                foreach ($rows as $row) {
                    abort_unless($this->policy->allows($company, 'maintain', $row['branch']), 403);
                    if (! (clone $plans)->where('fingerprint', $row['fingerprint'])->exists()) {
                        $this->directory->save('roster_plans', $row);
                        $added++;
                    }
                }
                $this->directory->audit($id, $user, 'roster.import', compact('period', 'added'));

                return "$added plans imported.";
            }
            if (isset($data['direction'])) {
                return $this->cost($user, $company, $data);
            }
            $plan = (clone $plans)->where('id', $data['plan'])->firstOrFail();
            $actual = $this->roster->actuals($company, $period)->where('d.id', $data['actual'])->where('d.nik', $plan->nik)->where('d.branch', $plan->branch)->firstOrFail();
            abort_if($plan->document_id || $plans->where('document_id', $actual->id)->exists(), 409);
            $this->directory->save('roster_plans', ['document_id' => $actual->id], $plan->id);
            $this->directory->audit($id, $user, 'roster.matched', $data);

            return 'Match saved.';
        });
    }

    private function cost(User $user, object $company, array $data): string
    {
        $actual = $this->roster->actuals($company, $data['period'])->where('d.id', $data['actual'])->lockForUpdate()->firstOrFail();
        $direction = $data['direction'];
        $before = $this->roster->costs([$actual->id])->where('direction', $direction)->lockForUpdate()->first();
        $legs = $this->roster->tickets($company)->where('d.trip_id', $actual->trip_id)->where('d.participant', $actual->participant)->where('d.is_return', $direction === 'Onsite')->lockForUpdate()->get();
        $values = ['roster_id' => $actual->id, 'direction' => $direction, 'reason' => $data['reason'], 'user_id' => $user->id];
        if (isset($data['ticket'])) {
            abort_unless($direction === 'Onsite' && $legs->isEmpty() && ! $before?->ticket_id, 409);
            $ticket = $this->roster->availableOnsite($company)->where('d.id', $data['ticket'])->where('d.nik', $actual->nik)->where('d.branch', $actual->branch)->lockForUpdate()->firstOrFail();
            $values['ticket_id'] = $ticket->id;
        } else {
            abort_unless($this->policy->allows($company, 'override', $actual->branch), 403);
            if ($before?->ticket_id) {
                $legs->push($this->roster->tickets($company)->where('d.id', $before->ticket_id)->lockForUpdate()->firstOrFail());
            }
            if ($legs->whereNotNull('actual_price')->isNotEmpty()) {
                throw ValidationException::withMessages(['amount' => 'A ticket price is already recorded.']);
            }
            $values += ['amount' => $data['amount'], 'departure' => $data['departure']];
        }
        $this->directory->save('roster_costs', $values, $before?->id);
        $this->directory->audit($company->id, $user, 'roster.cost', ['before' => $before, 'after' => $values]);

        return 'Travel cost saved.';
    }
}
