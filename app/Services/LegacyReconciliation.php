<?php

namespace App\Services;

use App\Models\User;
use App\Policies\CompanyPolicy;
use App\Repositories\Directory;
use App\Repositories\LegacyRecords;
use App\Repositories\Rules;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class LegacyReconciliation
{
    private const TYPES = ['ticket_requests' => 'Flight', 'train_requests' => 'Rail', 'surat_tugas' => 'STPD', 'business_trips' => 'FPD', 'cuti_rosters' => 'Roster'];

    private array $groups = [];

    private array $files = [];

    private string $reference = '';

    public function __construct(private Directory $directory, private LegacyRecords $records, private CompanyPolicy $policy, private Rules $rules) {}

    public function run(string $source, array $manifest, bool $apply): array
    {
        $this->groups = $this->files = [];
        $this->reference = $source;
        $code = LegacyIntake::SOURCES[$source] ?? null;
        $this->check($code && ($manifest['company'] ?? null) === $code && is_array($manifest['records'] ?? null) && ! empty(trim($manifest['reason'] ?? '')), 'Review company, reason and record mappings.');
        $company = $this->records->company($code);
        $reviewer = User::find($manifest['reviewer'] ?? 0);
        $scope = $reviewer ? $this->directory->memberships($reviewer)->get($company->id) : null;
        $this->check($scope && $this->policy->allows($scope, 'admin') && $this->policy->allows($scope, 'maintain') && in_array('*', $scope->branches, true), 'IT must identify a company-wide administrator with maintenance rights.');
        try {
            return $this->records->run($apply, function () use ($company, $source, $manifest, $reviewer, $scope, $apply): array {
                $this->directory->company($company->id);
                $staged = $this->records->staged($company->id, $source);
                $mappings = $manifest['records'];
                $this->check($staged->isNotEmpty() && ! array_diff_key($mappings, $staged->all()) && ! array_diff_key($staged->all(), $mappings), 'Map every staged source key exactly once.');
                $totals = [];
                $added = $replayed = $archived = 0;
                foreach ($mappings as $reference => $map) {
                    $this->reference = $reference;
                    $entry = $staged[$reference];
                    $row = decrypt($entry->payload);
                    $this->check(is_array($map), 'Missing resolution.');
                    $digest = hash('sha256', json_encode($map, JSON_THROW_ON_ERROR));
                    if ($entry->resolution) {
                        $resolution = decrypt($entry->resolution);
                        $this->check(hash_equals($resolution['digest'], $digest), 'Conflicting replay. Review the previous mapping.');
                        $target = $this->records->target($entry->target_table, $entry->target_id);
                        $this->check((bool) $target, 'Missing mapped target.');
                        if ($entry->target_table === 'documents' && isset(self::TYPES[$entry->source_table])) {
                            $this->verifyDocument($target, $resolution['checks']);
                            $this->tally($totals, $target);
                            $group = $map['group'] ?? $reference;
                            $this->groups[$group] = $this->records->target('trips', $target->trip_id);
                        }
                        if (in_array($entry->target_table, ['budgets', 'roster_plans'], true)) {
                            $this->tallyPlan($totals, $entry->target_table, $target);
                        }
                        $replayed++;

                        continue;
                    }
                    $checks = [];
                    if (! empty(trim($map['archive_reason'] ?? ''))) {
                        $this->check(empty($row['open_task']) && empty($map['route']), 'Operations must resolve open tasks.');
                        [$table,$id] = ['legacy_records', $entry->id];
                        $archived++;
                    } elseif (isset(self::TYPES[$entry->source_table])) {
                        $table = 'documents';
                        [$id,$checks] = $this->document($scope, $source, $entry, $row, $map, $staged, $apply);
                        $target = $this->records->target($table, $id);
                        $this->verifyDocument($target, $checks);
                        $this->tally($totals, $target);
                    } else {
                        [$table,$id] = $this->other($scope, $entry->source_table, $row, $map, $staged);
                        if (in_array($table, ['budgets', 'roster_plans'], true)) {
                            $this->tallyPlan($totals, $table, $this->records->target($table, $id));
                        }
                    }
                    $entry->target_table = $table;
                    $entry->target_id = $id;
                    $this->directory->save('legacy_records', ['target_table' => $table, 'target_id' => $id, 'issue' => null, 'resolution' => encrypt(['digest' => $digest, 'reviewer' => $reviewer->id, 'reason' => $manifest['reason'], 'map' => $map, 'checks' => $checks])], $entry->id);
                    $added++;
                }
                ksort($totals);
                $this->reference = $source;
                if (isset($manifest['totals']) || $apply) {
                    $this->check(is_array($manifest['totals'] ?? null) && $manifest['totals'] == $totals, 'Compare the rehearsal totals with independent source totals before applying.');
                }
                $result = ['company' => $company->code, 'rows' => $staged->count()] + compact('added', 'replayed', 'archived', 'totals');
                if ($added) {
                    $this->directory->audit($company->id, $reviewer, 'legacy.reconciled', $result);
                }

                return $result;
            });
        } catch (Throwable $error) {
            foreach ($this->files as $path) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }
    }

    private function check(bool $valid, string $message): void
    {
        if (! $valid) {
            throw new DomainException($this->reference.' · '.$message);
        }
    }

    private function amount(mixed $value): int
    {
        $this->check((is_int($value) || is_string($value)) && preg_match('/^\d{1,12}(?:\.0+)?$/D', (string) $value) === 1, 'Finance must reconcile the IDR amount without rounding.');

        return (int) $value;
    }

    private function date(mixed $value): string
    {
        $date = is_string($value) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
        $this->check($date && $date->format('Y-m-d') === $value, 'Operations must verify the date.');

        return $value;
    }

    private function owner(object $scope, string $id, ?string $branch = null): string
    {
        $user = User::find($id);
        $membership = $user ? $this->directory->memberships($user)->get($scope->id) : null;
        $this->check($membership && $membership->linked && (! $branch || in_array('*', $membership->branches, true) || in_array($branch, $membership->branches, true)), 'HR must verify the linked account and branch.');

        return $id;
    }

    private function employee(object $scope, array $row, array $map): object
    {
        $employee = $this->directory->employees($scope)->where('id', $map['employee'] ?? 0)->first();
        $this->check($employee && is_string($row['nik'] ?? null) && $employee->nik === $row['nik'], 'HR must explicitly match an employee and text NIK.');

        return $employee;
    }

    private function tallyPlan(array &$totals, string $table, object $target): void
    {
        $key = $target->period.' '.($table === 'budgets' ? 'RAB '.$target->category : 'Roster plan');
        $totals[$key] ??= ['rows' => 0, 'planned' => 0, 'count' => 0];
        $totals[$key]['rows']++;
        $totals[$key]['planned'] += $target->amount ?? $target->total;
        $totals[$key]['count'] += $target->count ?? 1;
    }

    private function other(object $scope, string $table, array $row, array $map, Collection $staged): array
    {
        if (in_array($table, ['externals', 'onboarding_user', 'flights'], true)) {
            $original = $staged->get($map['document'] ?? '');
            $this->check($original?->target_table === 'documents' && isset(self::TYPES[$original->source_table]), 'Link the reviewed participant or flight document first.');
            $document = $this->records->target('documents', $original->target_id);
            $snapshot = json_decode($document->snapshot, true);
            if ($table === 'onboarding_user') {
                $this->check($original->source_table === 'ticket_requests' && $original->source_key === (string) ($row['id_ticket'] ?? '') && $snapshot['person']['type'] === 'Onboarding', 'Check the onboarding ticket key.');
            } elseif ($table === 'externals') {
                $this->check(in_array($snapshot['person']['type'], ['Guest', 'Vendor', 'Unknown'], true) && ! empty($row['form']) && $row['form'] === $snapshot['legacy']['number'], 'Review the external traveler and form.');
            } else {
                $this->check($document->type === 'Flight', 'Review the flight link.');
            }

            return ['documents', $document->id];
        }
        if ($table === 'allowences') {
            $version = $this->rules->versions($scope->id)->firstWhere('id', $map['version'] ?? 0);
            $this->check($version && ! empty($row['jobLevel']), 'Finance must map the rate version and grade.');
            $rates = collect($version->settings['rates'])->whereStrict('grade', $row['jobLevel']);
            $this->check($rates->isNotEmpty() && $rates->every(fn (array $rate): bool => (int) $rate['pocket'] === $this->amount($row['pocketMoney'] ?? null) && (int) $rate['meal'] === $this->amount($row['mealAllowence'] ?? null)), 'Finance must reconcile the historic daily rates.');
            foreach (['rosterLeaveAllowanceNonKendariKDI', 'rosterLeaveAllowanceNonKendariSite', 'rosterLeaveAllowanceKendariKDI', 'rosterLeaveAllowanceKendariSite'] as $column) {
                if (isset($row[$column])) {
                    $rate = $rates->get($map['rates'][$column] ?? -1);
                    $this->check($rate && (int) $rate['roster'] === $this->amount($row[$column]), 'Finance must match the roster rate for '.$column);
                }
            }

            return ['travel_rules', $version->id];
        }
        if ($table === 'users') {
            return ['users', $this->owner($scope, $map['account'] ?? 0)];
        }
        if ($table === 'employees') {
            return ['employees', $this->employee($scope, $row, $map)->id];
        }
        if ($table === 'rabs') {
            $period = $map['period'] ?? $row['month'] ?? null;
            $category = $map['category'] ?? $row['type'] ?? null;
            $this->check(is_string($period) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $period) && in_array($category, ReportService::CATEGORIES, true), 'Finance must confirm month and category.');
            $id = $this->directory->save('budgets', compact('period', 'category') + ['company_id' => $scope->id, 'user_id' => $this->owner($scope, $map['owner'] ?? 0), 'count' => $this->amount($row['total'] ?? null), 'amount' => $this->amount($row['planned_amount'] ?? null), 'reason' => 'Legacy '.$this->reference]);

            return ['budgets', $id];
        }
        if ($table === 'plan_cuti_rosters') {
            $employee = $this->employee($scope, $row, $map);
            $start = $this->date($row['start_date'] ?? null);
            $end = $this->date($row['end_date'] ?? null);
            $this->check($end >= $start, 'Verify the roster period.');

            return ['roster_plans', $this->directory->save('roster_plans', ['company_id' => $scope->id, 'period' => substr($start, 0, 7), 'branch' => $employee->branch, 'nik' => $employee->nik, 'name' => $employee->name, 'start_date' => $start, 'end_date' => $end, 'total' => $this->amount($row['total'] ?? null), 'source' => json_encode($row), 'fingerprint' => hash('sha256', json_encode([$employee->nik, $start, $end]))])];
        }
        throw new DomainException($this->reference.' · Review the target or record a reason for archive-only retention.');
    }

    private function document(object $scope, string $source, object $entry, array $row, array $map, Collection $staged, bool $apply): array
    {
        $type = self::TYPES[$entry->source_table];
        $ticket = in_array($type, ['Rail', 'Flight'], true);
        $traveler = $map['traveler'] ?? 'Employee';
        $this->check(in_array($traveler, ['Employee', 'Guest', 'Vendor', 'Onboarding', 'Unknown'], true), 'Review traveler type.');
        $employee = $traveler === 'Employee' ? $this->employee($scope, $row, $map) : null;
        $name = $employee?->name ?? $map['name'] ?? null;
        $branch = $employee?->branch ?? $map['branch'] ?? null;
        $this->check(! empty($name) && ! empty($branch), 'Review external traveler and branch.');
        $owner = $this->owner($scope, $map['owner'] ?? 0, $branch);
        $reason = $map['reason'] ?? $row['jenis'] ?? ($type === 'Roster' ? 'Cuti Roster' : 'PerDin');
        $this->check(in_array($reason, Itinerary::REASONS, true), 'Review the trip reason.');
        $dateField = match ($type) {
            'Flight' => 'flight_date','Rail' => 'train_date',default => 'start_date'
        };
        $departure = $this->date($row[$dateField] ?? null);
        $start = $this->date($row['start_date'] ?? $departure);
        $end = $this->date($row['end_date'] ?? $start);
        $this->check($start <= $end, 'Check the travel period.');
        $amount = match ($type) {
            'STPD' => 0,'FPD' => $this->amount($row['total_amount'] ?? null),'Roster' => $this->amount($row['uang_cuti'] ?? null),default => $this->amount($row['price'] ?? null)
        };
        $actual = $row[$type === 'FPD' ? 'total' : 'actual_price'] ?? null;
        $actual = $actual !== null ? $this->amount($actual) : null;
        $status = $map['status'] ?? null;
        $this->check(in_array($status, $ticket ? ['pending', 'rejected', 'issued', 'complete', 'awaiting_ticket', 'replaced'] : ['pending', 'rejected', 'approved', 'complete'], true), 'Operations must confirm the workflow status.');
        $route = $map['route'] ?? [];
        $stage = $map['stage'] ?? 0;
        if ($status === 'pending') {
            $team = $this->rules->team($scope->id, 'approve', $branch)->except($owner);
            $this->check(is_array($route) && array_is_list($route) && isset($route[$stage]) && $stage >= 0 && ! array_diff(array_slice($route, $stage), $team->keys()->all()) && count(array_unique($route)) === count($route), 'Operations must resolve the open approval stage.');
        } else {
            $this->check(! $route && empty($row['open_task']), 'Review open tasks before closing a record.');
        }
        $this->check(! $ticket || $actual === null || in_array($status, ['complete', 'replaced'], true), 'Reconcile the ticket status and actual price.');
        $this->check($status !== 'complete' || $actual !== null, 'Finance must supply the posted actual.');
        $group = $map['group'] ?? $this->reference;
        $key = $map['participant'] ?? ($employee ? 'employee-'.$employee->id : $this->reference);
        $trip = $this->groups[$group] ?? null;
        if (! $trip) {
            $payload = compact('reason', 'start', 'end') + ['purpose' => $row['activity_purpose'] ?? $map['purpose'] ?? 'Historical travel', 'destination' => $row['destination_place'] ?? $row['destination'] ?? $map['destination'] ?? 'Legacy', 'people' => []];
            $tripId = $this->directory->save('trips', ['company_id' => $scope->id, 'user_id' => $owner, 'status' => 'legacy', 'reason' => $reason, 'departure' => $start, 'destination' => $payload['destination'], 'payload' => json_encode($payload), 'numbers' => '{}', 'planned' => 0, 'submitted_at' => $row['created_at'] ?? null]);
            $trip = $this->records->target('trips', $tripId);
        }
        $payload = json_decode($trip->payload, true);
        $numbers = json_decode($trip->numbers, true);
        $this->check($trip->user_id === $owner && ($ticket || ($start === $payload['start'] && $end === $payload['end'])), 'Review group ownership and travel dates.');
        if (in_array($type, ['STPD', 'FPD'], true)) {
            $this->check(! empty($row['no']) && (! isset($numbers[$type]) || $numbers[$type] === $row['no']), 'Review shared document number.');
            $numbers[$type] = $row['no'];
        }
        $person = collect($payload['people'])->firstWhere('key', $key);
        $nik = $employee?->nik;
        if (! $person) {
            $person = ['key' => $key, 'id' => (string) Str::uuid(), 'type' => $traveler, 'name' => $name, 'nik' => $nik, 'position' => $employee?->position ?? '', 'legs' => []];
            $payload['people'][] = $person;
        }
        $this->check($person['nik'] === $nik && $person['name'] === $name && $person['type'] === $traveler, 'Review conflicting participant identities.');
        $parent = null;
        if (isset($map['parent'])) {
            $parentEntry = $staged->get($map['parent']);
            $this->check($parentEntry?->target_table === 'documents' && in_array($map['link'] ?? null, ['return', 'replacement', 'revision'], true), 'Map the original ticket before the linked record.');
            $parent = $this->records->target('documents', $parentEntry->target_id);
            $this->check($ticket && $parent->trip_id === $trip->id && $parent->participant === $person['id'] && $parent->type === $type, 'Check the linked ticket and traveler.');
        }
        $leg = $ticket ? ['id' => (string) Str::uuid(), 'type' => $type, 'origin' => $row['route'] ?? '', 'destination' => $row['destination'] ?? '', 'carrier' => $row['departure_airline'] ?? $row['train_name'] ?? '', 'quote' => $amount] : null;
        $files = [];
        foreach (['attachment', 'ticket_screenshot', 'e_ticket'] as $column) {
            if (empty($row[$column])) {
                continue;
            }
            $file = $this->file($source, $scope->code, $entry->id, $column, $row, $apply);
            $files[$column] = $file;
            if ($column !== 'e_ticket') {
                $proof = $this->directory->save('proofs', ['trip_id' => $trip->id, 'leg' => $leg['id'] ?? $person['id'], 'path' => $file['path'], 'name' => basename($row[$column])]);
                if ($leg) {
                    $leg['proof'] = $proof;
                } else {
                    $person['proof'] = $proof;
                }
            }
        }
        $this->check(! $ticket || ! in_array($status, ['issued', 'complete'], true) || isset($files['e_ticket']), 'Operations must verify the issued ticket file.');
        $person['costs'] = ['plan' => $amount, 'pocket' => $row['allowance'] ?? 0, 'meals' => $row['day_meal'] ?? 0, 'advance' => $row['cash_advance_amount'] ?? 0];
        if (! empty($row['hotel_name'])) {
            $person['lodging'] = 'Hotel';
            $person['hotel'] = $row['hotel_name'];
            $person['hotel_price'] = $this->amount($row['hotel_price'] ?? null);
        }
        $history = ['reference' => $this->reference, 'number' => $row['no'] ?? $row['form'] ?? '', 'raw_status' => $row['status'] ?? null, 'raw_approval' => $row['status_approval'] ?? null];
        $snapshot = compact('person', 'leg') + ['legacy' => $history, 'trip' => array_diff_key($payload, ['people' => true]), 'region' => $row['region'] ?? $scope->code];
        $actualDate = $row['actual_flight_date'] ?? $row['actual_train_date'] ?? $row['actual_start_date'] ?? null;
        $actualData = ['depart' => $actualDate ? $this->date($actualDate) : $departure, 'hotel' => $this->amount($row['hotel'] ?? 0)];
        $id = $this->directory->save('documents', compact('type', 'branch', 'departure', 'nik', 'status', 'stage', 'amount') + [
            'trip_id' => $trip->id, 'participant' => $person['id'], 'traveler' => $name, 'leg' => $leg['id'] ?? null, 'ticket_reason' => $ticket ? $reason : null,
            'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'actual_price' => $actual, 'actual' => $actual !== null ? json_encode($actualData) : null,
            'assignee' => $route[$stage] ?? null, 'route' => json_encode($route), 'ticket' => $files['e_ticket']['path'] ?? null,
            'parent_id' => $parent?->id, 'link_type' => $map['link'] ?? null, 'is_return' => ($map['link'] ?? '') === 'return' || ($parent?->is_return ?? false),
        ]);
        $this->directory->save('trips', ['planned' => $trip->planned + (in_array($status, ['replaced', 'rejected'], true) ? 0 : $amount), 'payload' => json_encode($payload), 'numbers' => json_encode($numbers)], $trip->id);
        $this->groups[$group] = $this->records->target('trips', $trip->id);

        return [$id, compact('amount', 'actual', 'files', 'type', 'departure', 'status')];
    }

    private function file(string $source, string $code, string $id, string $column, array $row, bool $apply): array
    {
        $disk = Storage::disk('local');
        $name = $row[$column];
        $hash = $row[$column.'_sha256'] ?? $row['file_hash'] ?? null;
        $this->check(is_string($name) && preg_match('/^[a-zA-Z0-9_. -]+\.(pdf|jpg|jpeg|png)$/iD', $name) && is_string($hash) && preg_match('/^[a-f0-9]{64}$/D', $hash), 'Operations must provide a safe local filename and SHA-256.');
        $input = "legacy-input/$source/$name";
        $this->check($disk->exists($input) && ! is_link($disk->path($input)) && hash_equals($hash, hash_file('sha256', $disk->path($input))), 'Operations file missing or hash mismatch.');
        $path = "companies/$code/legacy/$id/$column-".Str::uuid().'.'.strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($apply) {
            $this->check($disk->copy($input, $path), 'Private file copy failed.');
            $this->files[] = $path;
        }

        return ['path' => $apply ? $path : $input, 'hash' => $hash];
    }

    private function verifyDocument(object $document, array $checks): void
    {
        $this->check($document->amount === $checks['amount'] && $document->actual_price === $checks['actual'] && $document->departure === $checks['departure'] && $document->type === $checks['type'] && $document->status === $checks['status'], 'Reconciliation discrepancy. Preserve the existing record.');
        $disk = Storage::disk('local');
        foreach ($checks['files'] as $file) {
            $this->check($disk->exists($file['path']) && hash_equals($file['hash'], hash_file('sha256', $disk->path($file['path']))), 'Operations file reconciliation failed.');
        }
    }

    private function tally(array &$totals, object $document): void
    {
        $key = substr($document->departure, 0, 7).' '.$document->type;
        $totals[$key] ??= ['rows' => 0, 'planned' => 0, 'actual' => 0, 'open' => 0, 'files' => 0];
        $totals[$key]['rows']++;
        $totals[$key]['planned'] += $document->amount;
        $totals[$key]['actual'] += $document->actual_price ?? 0;
        $totals[$key]['open'] += (int) in_array($document->status, ['pending', 'awaiting_ticket', 'issued'], true);
        $snapshot = json_decode($document->snapshot, true);
        $totals[$key]['files'] += (int) isset($document->ticket) + (int) isset($snapshot['leg']['proof']) + (int) isset($snapshot['person']['proof']);
    }
}
