<?php

namespace App\Services;

use App\Models\User;
use App\Policies\CompanyPolicy;
use App\Repositories\Directory;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class DirectoryService
{
    public function __construct(private Directory $directory, private CompanyPolicy $policy) {}

    public function companies(User $user, string $search, string $status): Collection
    {
        return $this->directory->memberships($user)->filter(fn (object $company) => $this->policy->allows($company, 'admin') && (! $status || $company->status === $status)
            && str_contains(mb_strtolower("$company->code $company->name $company->legal_name"), mb_strtolower($search)));
    }

    public function saveCompany(User $user, ?int $id, array $data): void
    {
        $this->directory->transaction(function () use ($user, $id, $data): void {
            $before = $id ? $this->policy->require($user, $id, 'admin') : null;
            abort_unless($before || $user->can_create_company, 403);
            if (isset($data['logo'])) {
                $data['logo'] = $data['logo']->store('logos', 'local') ?: abort(503);
            }
            if (! $before) {
                $data['code'] = strtoupper($data['code']);
            }
            $company = $this->directory->save('companies', $data, $id);
            if (! $before) {
                $this->directory->provision($user, $this->directory->company($company), null, ['admin'], ['*'], true);
            }
            $this->directory->audit($company, $user, 'company.saved', compact('before', 'data'));
        });
    }

    private function administrator(User $actor, int $id): object
    {
        $company = $this->policy->require($actor, $id, 'admin');
        abort_unless(in_array('*', $company->branches, true), 403);

        return $company;
    }

    public function staff(User $actor, int $id): array
    {
        $company = $this->administrator($actor, $id);
        $members = $this->directory->staff($id);
        $employees = $this->directory->employees($company)->where('active', true)->orderBy('name')->get(['name', 'branch', 'nik']);

        return compact('members', 'employees', 'company');
    }

    public function grant(User $actor, int $id, array $data): void
    {
        $this->directory->transaction(function () use ($actor, $id, $data): void {
            $this->directory->company($id);
            $company = $this->administrator($actor, $id);
            $permissions = $data['permissions'] ?? [];
            $branches = array_values(array_unique(array_filter(array_map('trim', explode(',', $data['branches'])))));
            $employee = $this->directory->employees($company)->where('nik', $data['nik'])->lockForUpdate()->first();
            if (! $employee || (! $employee->active && $data['active']) || ! $branches) {
                throw ValidationException::withMessages(['nik' => 'Check employee NIK, active status and assigned branches.']);
            }
            $account = $this->directory->staffAccount($data['email'], $employee);
            abort_if($account->is($actor) || $employee->id === $company->employee_id, 403);
            $members = $this->directory->staff($id);
            $existing = $members->firstWhere('user_id', $account->id);
            $assigned = $members->firstWhere('employee_id', $employee->id);
            if (($assigned && $assigned->user_id !== $account->id) || ($existing?->employee_id && $existing->employee_id !== $employee->id)) {
                throw ValidationException::withMessages(['nik' => 'This identity already has a different verified link.']);
            }
            $protected = ['activate', 'override', 'combined', 'admin'];
            $before = $existing ? json_decode($existing->permissions, true) : [];
            abort_if(array_diff(array_intersect($protected, array_merge($permissions, $before)), $company->permissions), 403);
            $this->directory->provision($account, $company, $employee->id, $permissions, $branches, (bool) $data['active']);
            $this->directory->audit($id, $actor, 'staff.access', ['user_id' => $account->id, 'reason' => $data['reason'], 'permissions' => $permissions, 'active' => $data['active']]);
        });
    }

    public function employees(User $user, int $id, string $search): array
    {
        $company = $this->policy->require($user, $id, 'maintain');
        $employees = $this->directory->employees($company)->whereAny(['name', 'nik', 'branch'], 'like', "%$search%")->orderBy('name')->orderBy('id')->paginate(15)->withQueryString();

        return compact('company', 'employees');
    }

    public static function phone(string $number): string
    {
        return preg_replace('/^(?:\\+?62|0)/', '+62', $number);
    }

    public function saveEmployee(User $user, int $id, ?int $employee, array $data): void
    {
        $this->directory->transaction(function () use ($user, $id, $employee, $data): void {
            $company = $this->policy->require($user, $id, 'maintain', $data['branch']);
            $before = $employee ? $this->directory->employees($company)->where('id', $employee)->lockForUpdate()->firstOrFail() : null;
            $data['phone'] = self::phone($data['phone']);
            $data['revision'] = ($before?->revision ?? 0) + 1;
            $data['company_id'] = $id;
            $key = $this->directory->save('employees', $data, $employee);
            $this->directory->audit($id,$user,'employee.saved',compact('key','before','data'));
        });
    }
}
