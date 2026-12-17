<?php

namespace App\Services;

use App\Models\User;
use App\Policies\CompanyPolicy;
use App\Repositories\Directory;
use Illuminate\Support\Collection;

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
            $key = $this->directory->save('employees',$data,$employee);
            $this->directory->audit($id,$user,'employee.saved',compact('key','before','data'));
        });
    }
}
