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

class RosterService
{
    public function __construct(private Directory $directory, private CompanyPolicy $policy, private Roster $roster) {}

    public function index(User $user, int $id, array $data): array
    {
        $company = $this->policy->require($user, $id, 'maintain');
        $period = $data['period'] ?? now($company->timezone)->format('Y-m');
        $plans = $this->roster->plans($company, $period)->orderBy('start_date')->get();
        $actuals = $this->roster->actuals($company, $period)->get()->keyBy('id');
        $unmatched = $actuals->except($plans->pluck('document_id')->filter()->all());
        foreach ($plans as $plan) {
            $plan->candidates = $plan->document_id ? $actuals->only($plan->document_id) : $unmatched->whereStrict('nik', $plan->nik);
        }

        return compact('company', 'period', 'plans', 'unmatched');
    }

    public function preview(User $user, int $id, array $data): array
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

    public function save(User $user, int $id, array $data): string
    {
        return $this->directory->transaction(function () use ($user, $id, $data): string {
            $this->directory->company($id);
            $company = $this->policy->require($user, $id, 'maintain');
            $period = $data['period'];
            $plans = $this->roster->plans($company, $period);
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
            $plan = (clone $plans)->where('id', $data['plan'])->firstOrFail();
            $actual = $this->roster->actuals($company, $period)->where('d.id', $data['actual'])->where('d.nik', $plan->nik)->firstOrFail();
            abort_if($plan->document_id || $plans->where('document_id', $actual->id)->exists(), 409);
            $this->directory->save('roster_plans', ['document_id' => $actual->id], $plan->id);
            $this->directory->audit($id, $user, 'roster.matched', $data);

            return 'Match saved.';
        });
    }
}
