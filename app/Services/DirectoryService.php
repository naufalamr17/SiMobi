<?php

namespace App\Services;

use App\Http\Requests\DirectoryRequest;
use App\Models\User;
use App\Policies\CompanyPolicy;
use App\Repositories\Directory;
use App\Repositories\History;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DirectoryService
{
    public function __construct(private Directory $directory, private CompanyPolicy $policy) {}

    public function companies(User $user, string $search, string $status): Collection
    {
        return $this->directory->memberships($user, $status === 'deleted')->filter(fn (object $company) => $this->policy->allows($company, 'admin')
            && ($status === 'deleted' ? $company->deleted_at !== null && in_array('*', $company->branches, true) : (! $status || $company->status === $status))
            && str_contains(mb_strtolower("$company->code $company->name $company->legal_name"), mb_strtolower($search)));
    }

    public function saveCompany(User $user, ?string $id, array $data): void
    {
        $this->directory->transaction(function () use ($user, $id, $data): void {
            if ($id) {
                $this->directory->company($id);
            }
            $before = $id ? $this->policy->require($user, $id, 'admin') : null;
            abort_unless($before || $user->can_create_company, 403);
            if (isset($data['logo'])) {
                $data['logo'] = $data['logo']->store('logos', 'local') ?: abort(503);
            }
            if (! $before) {
                $data['code'] = strtoupper($data['code']);
            }
            if ($id) {
                $this->directory->edit($user, $id, 'companies', $id, $data, 'Company details');

                return;
            }
            $company = $this->directory->save('companies', $data);
            if (! $before) {
                $this->directory->provision($user, $this->directory->company($company), null, ['admin'], ['*'], true);
            }
            $this->directory->audit($company, $user, 'company.saved', compact('before', 'data'));
        });
    }

    private function administrator(User $actor, string $id): object
    {
        $company = $this->policy->require($actor, $id, 'admin');
        abort_unless(in_array('*', $company->branches, true), 403);

        return $company;
    }

    public function staff(User $actor, ?string $id, array $filters): array
    {
        $scopes = $this->policy->scopes($actor, 'admin', $id);
        $company = $scopes->get($id);
        $query = $this->directory->staffList($company ? [$id] : $scopes->keys()->all());
        if (! $company && $scopes->count() === 1) {
            $company = $scopes->first();
        }
        $editing = isset($filters['edit']) ? (clone $query)->where('m.id', $filters['edit'])->firstOrFail() : null;
        if ($editing) {
            abort_if($editing->user_id === $actor->id, 403);
            $company = $scopes->get($editing->company_id);
        }
        $members = $query->when($filters['q'] ?? null, fn ($q, $search) => $q->whereAny(['u.name', 'u.email', 'e.nik', 'e.branch'], 'like', "%$search%"))
            ->paginate(20)->withQueryString();
        $employees = $company ? $this->directory->employees($company)->where('active', true)->orderBy('name')->get(['name', 'branch', 'nik']) : collect();

        return compact('scopes', 'company', 'members', 'employees', 'editing');
    }

    public function staffExport(User $actor, string $id): StreamedResponse
    {
        $company = $this->administrator($actor, $id);
        $this->policy->require($actor, $id, 'export');
        $rows = $this->directory->staff($id)->map(fn (object $member) => [
            $company->code, $member->nik, $member->name, $member->email, $member->organization,
            $member->position, $member->branch, CompanyPolicy::role($member) ?? 'Legacy access',
            $member->active ? 'Active' : 'Disabled',
        ]);
        $this->directory->audit($id, $actor, 'staff.export', ['count' => $rows->count()]);

        return app(ReportService::class)->spreadsheet(['company', 'nik', 'name', 'email', 'department', 'position', 'branch', 'role', 'status'], $rows, "$company->code-users");
    }

    public function saveRoles(User $actor, string $id, array $data): void
    {
        $this->directory->transaction(function () use ($actor, $id, $data): void {
            $company = $this->directory->company($id);
            $scope = $this->administrator($actor, $id);
            abort_if(array_diff(CompanyPolicy::PERMISSIONS, $scope->permissions), 403);
            $before = CompanyPolicy::matrix($company);
            if (! hash_equals(hash('sha256', json_encode($before)), $data['version'])) {
                throw ValidationException::withMessages(['grants' => 'The matrix has changed. Reload it before saving.']);
            }

            $matrix = CompanyPolicy::ROLES;
            foreach (array_keys($matrix) as $role) {
                if ($role !== 'Administrator') {
                    $matrix[$role] = array_values(array_intersect(CompanyPolicy::EDITABLE, $data['grants'][$role] ?? []));
                }
            }
            $history = new History;
            foreach ($this->directory->staff($id) as $member) {
                $role = CompanyPolicy::role($member);
                if (! $role || $before[$role] === $matrix[$role]) {
                    continue;
                }
                if (! in_array('approve', $matrix[$role], true) && $history->hasWork($id, $member->user_id)) {
                    throw ValidationException::withMessages(['grants' => "Reassign pending approvals for $member->name first."]);
                }
                $this->directory->save('memberships', ['role' => $role, 'permissions' => json_encode($matrix[$role])], $member->id);
            }
            $this->directory->save('companies', ['role_matrix' => json_encode($matrix)], $id);
            $this->directory->audit($id, $actor, 'roles.updated', compact('before', 'matrix'));
        });
    }

    public function grant(User $actor, string $id, array $data): void
    {
        $this->directory->transaction(function () use ($actor, $id, $data): void {
            $this->directory->company($id);
            $company = $this->administrator($actor, $id);
            $role = $data['role'];
            $permissions = CompanyPolicy::matrix($company)[$role];
            $branches = array_values(array_unique(array_filter(array_map('trim', explode(',', $data['branches'])))));
            $employee = $this->directory->employees($company)->where('nik', $data['nik'])->lockForUpdate()->first();
            if ($role === 'Administrator') {
                $branches = ['*'];
            }
            if (! $employee || (! $employee->active && $data['active']) || ! $branches) {
                throw ValidationException::withMessages(['nik' => 'Check employee NIK, active status and assigned branches.']);
            }
            $account = $this->directory->staffAccount($data['email'], $employee, $data['password'] ?? null);
            abort_if($account->is($actor) || $employee->id === $company->employee_id, 403);
            $members = $this->directory->staff($id);
            $existing = $members->firstWhere('user_id', $account->id);
            if (isset($data['password']) && ! $account->wasRecentlyCreated) {
                throw ValidationException::withMessages(['password' => 'Existing accounts keep their password. Leave both password fields empty.']);
            }
            $assigned = $members->firstWhere('employee_id', $employee->id);
            if (($assigned && $assigned->user_id !== $account->id) || ($existing?->employee_id && $existing->employee_id !== $employee->id)) {
                throw ValidationException::withMessages(['nik' => 'This identity already has a different verified link.']);
            }
            $protected = ['activate', 'override', 'combined', 'admin'];
            $before = $existing ? json_decode($existing->permissions, true) : [];
            abort_if(array_diff(array_intersect($protected, array_merge($permissions, $before)), $company->permissions), 403);
            if ($existing) {
                $history = new History;
                $original = $history->record($id, 'memberships', $existing->id);
                if ($history->hasWork($id, $account->id) && (! $data['active'] || ! in_array('approve', $permissions, true) || array_diff(json_decode($original->branches, true), $branches))) {
                    throw ValidationException::withMessages(['role' => 'Reassign pending approvals first.']);
                }
            }
            $this->directory->provision($account, $company, $employee->id, $permissions, $branches, (bool) $data['active'], $role);
            if ($existing) {
                $history->log($actor, $id, 'memberships', $original, $history->record($id, 'memberships', $existing->id), 'edited', $data['reason']);

                return;
            }
            $this->directory->audit($id, $actor, 'staff.access', ['user_id' => $account->id, 'reason' => $data['reason'], 'role' => $role, 'permissions' => $permissions, 'active' => $data['active']]);
        });
    }

    public const COLUMNS = ['nik', 'name', 'branch', 'position', 'organization', 'grade', 'phone', 'poh', 'accommodation'];

    public function batch(User $actor, string $id, UploadedFile $file): int
    {
        return $this->directory->transaction(function () use ($actor, $id, $file): int {
            $this->directory->company($id);
            $scope = $this->directory->memberships($actor)->get($id);
            $bootstrap = $scope && $this->policy->allows($scope, 'admin') && in_array('*', $scope->branches, true) && ! $this->directory->employees($scope)->exists();
            if (! $bootstrap) {
                $this->policy->require($actor, $id, 'maintain');
            }
            $stream = $file->openFile('r');
            $stream->setCsvControl(',', '"', '');
            $headers = $stream->fgetcsv();
            if ($headers !== self::COLUMNS) {
                throw ValidationException::withMessages(['file' => 'Expected CSV columns: '.implode(',', self::COLUMNS)]);
            }
            $count = 0;
            while (! $stream->eof()) {
                $row = $stream->fgetcsv();
                if (! $row || $row === [null]) {
                    continue;
                }
                $line = $count + 2;
                if (count($row) !== count(self::COLUMNS)) {
                    throw ValidationException::withMessages(['file' => "Row $line has the wrong column count."]);
                }
                $values = array_combine(self::COLUMNS, array_map('trim', $row));
                $validator = Validator::make($values, DirectoryRequest::employeeRules($id));
                if ($validator->fails()) {
                    throw ValidationException::withMessages(['file' => "Row $line · ".$validator->errors()->first()]);
                }
                abort_unless($bootstrap || $this->policy->allows($scope, 'maintain', $values['branch']), 403);
                $values['phone'] = self::phone($values['phone']);
                $this->directory->save('employees', $values + ['company_id' => $id]);
                $count++;
            }
            $this->directory->audit($id, $actor, 'employees.import', compact('count'));

            return $count;
        });
    }

    public function export(User $user, string $id, string $search): StreamedResponse
    {
        $company = $this->policy->require($user, $id, 'maintain');
        abort_unless($this->policy->allows($company, 'export'), 403);
        $fields = [...self::COLUMNS, 'active'];
        $employees = $this->directory->employees($company)->whereAny(['name', 'nik', 'branch'], 'like', "%$search%")->orderBy('name')->orderBy('id')->get($fields);
        $rows = $employees->map(fn (object $row) => [$company->code, ...array_values((array) $row)]);
        $this->directory->audit($id, $user, 'employees.export', compact('search'));

        return app(ReportService::class)->spreadsheet(['company', ...$fields], $rows, "$company->code-employees");
    }

    public function employees(User $user, ?string $id, array $filters): array
    {
        $scopes = $this->policy->scopes($user, 'maintain', $id);
        $company = $scopes->get($id);
        $query = $this->directory->employeeList($company ? $scopes->only($id) : $scopes);
        $editing = isset($filters['edit']) ? (clone $query)->where('id', $filters['edit'])->firstOrFail() : null;
        if ($editing) {
            $company = $scopes->get($editing->company_id);
        }
        $search = $filters['q'] ?? '';
        $employees = $query->whereAny(['name', 'nik', 'branch'], 'like', "%$search%")
            ->orderBy('name')->orderBy('id')->paginate(15)->withQueryString();

        return compact('scopes', 'company', 'employees', 'editing');
    }

    public static function phone(string $number): string
    {
        return preg_replace('/^(?:\\+?62|0)/', '+62', $number);
    }

    public function saveEmployee(User $user, string $id, ?string $employee, array $data): void
    {
        $this->directory->transaction(function () use ($user, $id, $employee, $data): void {
            $company = $this->policy->require($user, $id, 'maintain', $data['branch']);
            $before = $employee ? $this->directory->employees($company)->where('id', $employee)->lockForUpdate()->firstOrFail() : null;
            $data['phone'] = self::phone($data['phone']);
            $data['revision'] = ($before?->revision ?? 0) + 1;
            $data['company_id'] = $id;
            if ($employee) {
                $this->directory->edit($user, $id, 'employees', $employee, $data, 'Employee details');

                return;
            }
            $key = $this->directory->save('employees', $data);
            $this->directory->audit($id, $user, 'employee.saved', compact('key', 'before', 'data'));
        });
    }
}
