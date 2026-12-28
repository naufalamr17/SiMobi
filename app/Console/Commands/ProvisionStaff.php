<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Policies\CompanyPolicy;
use App\Repositories\Directory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ProvisionStaff extends Command
{
    protected $signature = 'simobi:staff {email} {company} {--name=} {--nik=} {--branch=*} {--permission=*} {--object-id=} {--create-company} {--revoke} {--disable}';

    protected $description = 'Provision verified staff or replace their company access. Supply each branch and permission separately.';

    public function handle(Directory $directory): int
    {
        $email = strtolower($this->argument('email'));
        $company = DB::table('companies')->where('code', $this->argument('company'))->firstOrFail();
        $user = User::firstOrNew(['email' => $email]);
        $revoke = $this->option('revoke') || $this->option('disable');
        $permissions = $this->option('permission');
        $branches = $this->option('branch');
        $object = $this->option('object-id');
        $tenant = config('services.microsoft.tenant');
        Validator::make(compact('email', 'permissions', 'branches', 'object', 'tenant'), [
            'email' => 'required|email', 'permissions.*' => Rule::in(CompanyPolicy::PERMISSIONS),
            'branches' => [$revoke ? 'nullable' : 'required', 'array'], 'object' => 'nullable|uuid', 'tenant' => ['nullable', 'required_with:object', 'uuid'],
        ])->validate();
        if (! $user->exists) {
            if ($revoke || ! $this->option('name')) {
                $this->error('New accounts need --name.');

                return self::FAILURE;
            }
            $password = $object ? bin2hex(random_bytes(32)) : $this->secret('Initial password (12–72 characters)', false);
            if (Validator::make(compact('password'), ['password' => 'required|string|min:12|max:72'])->fails()) {
                $this->error('New accounts need an initial password of 12–72 characters or a linked Microsoft identity.');

                return self::FAILURE;
            }
            $user->name = $this->option('name');
            $user->password = $password;
            $user->email_verified_at = now();
        }
        $employee = $this->option('nik') !== null ? DB::table('employees')->where('company_id', $company->id)->where('nik', $this->option('nik'))->firstOrFail() : null;
        if ($object) {
            $user->microsoft_identity = strtolower($tenant.'/'.$object);
        }
        if ($this->option('create-company')) {
            $user->can_create_company = true;
        }
        if ($this->option('disable')) {
            $user->active = false;
        }
        $directory->transaction(function () use ($user, $directory, $company, $employee, $permissions, $branches, $revoke): void {
            $user->save();
            $directory->provision($user, $company, $employee?->id, $permissions, $branches, ! $revoke);
        });
        $this->info('Access saved.');

        return self::SUCCESS;
    }
}
