<?php

namespace App\Repositories;

use App\Models\User;
use App\Policies\CompanyPolicy;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Directory
{
    public function transaction(Closure $operation): mixed
    {
        return DB::transaction($operation, 3);
    }

    public function memberships(User $user, bool $includeDeleted = false): Collection
    {
        if (! $user->active) {
            return collect();
        }

        return DB::table('memberships as m')->join('companies as c', 'm.company_id', '=', 'c.id')
            ->leftJoin('employees as e', 'm.employee_id', '=', 'e.id')
            ->where('m.user_id', $user->id)->where('m.active', true)
            ->when(! $includeDeleted, fn (Builder $query) => $query->whereNull('c.deleted_at'))
            ->select('c.*', 'm.permissions', 'm.branches', 'm.employee_id', 'e.active as linked', 'e.branch as home', 'e.nik')
            ->orderBy('c.code')->get()->keyBy('id')->each(function (object $company): void {
                $company->permissions = json_decode($company->permissions, true);
                $company->branches = json_decode($company->branches, true);
            });
    }

    public function employeeList(Collection $scopes): Builder
    {
        return DB::table('employees')->whereNull('deleted_at')->where(function (Builder $query) use ($scopes): void {
            foreach ($scopes as $scope) {
                $query->orWhere(function (Builder $branch) use ($scope): void {
                    $branch->where('company_id', $scope->id)
                        ->when(! in_array('*', $scope->branches, true), fn (Builder $q) => $q->whereIn('branch', $scope->branches));
                });
            }
        });
    }

    public function employees(object $company): Builder
    {
        return $this->employeeList(collect([$company]));
    }

    public function company(string $id, bool $includeDeleted = false): object
    {
        return DB::table('companies')->where('id', $id)
            ->when(! $includeDeleted, fn (Builder $query) => $query->whereNull('deleted_at'))
            ->lockForUpdate()->firstOrFail();
    }

    public function save(string $table, array $data, ?string $id = null): string
    {
        $data['updated_at'] = now();
        if ($id) {
            DB::table($table)->where('id', $id)->update($data);

            return $id;
        }

        $id = (string) Str::uuid7();
        DB::table($table)->insert(['id' => $id] + $data + ['created_at' => now()]);

        return $id;
    }

    public function edit(User $actor, string $company, string $table, string $key, array $values, string $reason): void
    {
        $history = new History;
        $before = $history->record($company, $table, $key);
        $this->save($table, $values, $key);
        $history->log($actor, $company, $table, $before, $history->record($company, $table, $key), 'edited', $reason);
    }

    public function audit(string $company, User $user, string $event, array $details): void
    {
        $this->save('audits', ['company_id' => $company, 'user_id' => $user->id, 'event' => $event, 'details' => encrypt($details)]);
    }

    public function staffList(array $companies): Builder
    {
        return DB::table('memberships as m')->join('users as u', 'u.id', '=', 'm.user_id')
            ->leftJoin('employees as e', 'e.id', '=', 'm.employee_id')
            ->whereIn('m.company_id', $companies)->whereNull('m.deleted_at')
            ->select('m.*', 'u.email', 'u.name', 'e.nik', 'e.organization', 'e.position', 'e.branch')
            ->orderBy('u.name')->orderBy('m.id');
    }

    public function staff(string $company): Collection
    {
        return $this->staffList([$company])->get();
    }

    public function staffAccount(string $email, object $employee, ?string $password = null): User
    {
        $user = User::firstOrNew(['email' => strtolower($email)]);
        if (! $user->exists) {
            if ($password === null) {
                throw ValidationException::withMessages(['password' => 'Set an initial password for new accounts.']);
            }
            $user->name = $employee->name;
            $user->password = $password;
            $user->email_verified_at = now();
            $user->save();
        }

        return $user;
    }

    public function account(string $identity): ?User
    {
        return User::where('active', true)->where('microsoft_identity', $identity)->first();
    }

    public function provision(User $user, object $company, ?string $employee, array $permissions, array $branches, bool $active, ?string $role = null): void
    {
        $existing = DB::table('memberships')->where('company_id', $company->id)->where('user_id', $user->id)->first();
        abort_if($existing?->deleted_at !== null, 409, 'Restore this user from the activity log first.');
        $role ??= CompanyPolicy::roleFor($permissions);
        if ($role) {
            $permissions = CompanyPolicy::matrix($company)[$role];
        }
        $this->save('memberships', [
            'role' => $role,
            'company_id' => $company->id, 'user_id' => $user->id, 'employee_id' => $employee, 'active' => $active,
            'permissions' => json_encode($permissions), 'branches' => json_encode($branches),
        ], $existing?->id);
        $this->audit($company->id, $user, 'membership.provisioned', [
            'operator' => get_current_user(), 'before' => $existing, 'permissions' => $permissions, 'branches' => $branches, 'active' => $active,
        ]);
    }
}
