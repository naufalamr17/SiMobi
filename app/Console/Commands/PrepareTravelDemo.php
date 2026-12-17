<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Policies\CompanyPolicy;
use App\Repositories\Directory;
use App\Services\RuleService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class PrepareTravelDemo extends Command
{
    protected $signature = 'simobi:demo {admin : Verified local account ID}';

    protected $description = 'Prepare the empty local MLP and EMAS directories with synthetic staff and test rules';

    public function handle(Directory $directory, RuleService $service): int
    {
        if (! app()->environment(['local', 'testing']) || ! in_array(config('mail.default'), ['array', 'log'], true)) {
            $this->error('Requires a local database and log or array mail.');

            return self::FAILURE;
        }
        $disk = Storage::disk('local');
        $path = 'simobi-demo-login.txt';
        $admin = User::where('active', true)->whereNotNull('email_verified_at')->findOrFail($this->argument('admin'));
        $companies = DB::table('companies')->whereIn('code', ['MLP', 'EMAS'])->where('status', 'draft')->orderBy('id')->get();
        if ($companies->count() !== 2 || $disk->exists($path)) {
            $this->error('This demo requires both companies in Draft and a new login file.');

            return self::FAILURE;
        }
        $created = false;
        try {
            DB::transaction(function () use ($directory, $service, $admin, $companies, $disk, $path, &$created): void {
                foreach ($companies as $company) {
                    $directory->company($company->id);
                    foreach (['memberships', 'employees', 'travel_rules', 'trips'] as $table) {
                        if (DB::table($table)->where('company_id', $company->id)->exists()) {
                            throw new RuntimeException('Demo requires empty company directories.');
                        }
                    }
                }
                $logins = [];
                $accounts = ['admin' => $admin];
                foreach (['requester', 'reviewer', 'operations'] as $role) {
                    $email = $role.'@simobi.example.invalid';
                    $password = Str::random(24);
                    $account = new User(['name' => 'Demo '.ucfirst($role), 'email' => $email, 'password' => $password]);
                    $account->email_verified_at = now();
                    $account->save();
                    $accounts[$role] = $account;
                    $logins[] = $email.'    '.$password;
                }
                $admin->can_create_company = true;
                $admin->save();
                foreach ($companies as $company) {
                    $sequence = 0;
                    foreach ($accounts as $role => $account) {
                        $permissions = match ($role) {
                            'admin' => CompanyPolicy::PERMISSIONS,
                            'requester' => ['submit'],
                            'reviewer' => ['approve', 'admin'],
                            'operations' => ['issue', 'actual', 'reports', 'export'],
                        };
                        $sequence++;
                        $employee = $directory->save('employees', [
                            'company_id' => $company->id, 'nik' => sprintf('DEMO%04d', $sequence), 'name' => $role === 'admin' ? 'Demo Administrator' : $account->name,
                            'phone' => '+628000000000'.$sequence, 'organization' => 'Demo', 'position' => ucfirst($role), 'grade' => 'DEMO',
                            'branch' => 'Head Office', 'poh' => 'Kendari', 'accommodation' => 'Plane',
                        ]);
                        $directory->provision($account, $company, $employee, $permissions, ['*'], true);
                    }
                    $reviewer = $accounts['reviewer']->id;
                    $service->publish($admin, $company->id, [
                        'action' => 'publish', 'reason' => 'Synthetic local workflow test', 'effective' => now($company->timezone)->subDay()->toDateString(),
                        'prefix' => $company->code, 'region' => 'J', 'sequence' => 1, 'external' => 'both', 'threshold' => 1000000,
                        'backup' => 'backup@simobi.example.invalid', 'digest' => '08:00',
                        'routes' => array_fill_keys(['STPD', 'FPD', 'Flight', 'Rail', 'High'], [$reviewer]),
                        'rates' => [['grade' => 'DEMO', 'branch' => '*', 'poh' => '*', 'pocket' => 50000, 'meal' => 120000, 'roster' => 250000]],
                    ]);
                    $service->toggle($admin, $company->id);
                }
                $created = $disk->put($path, implode(PHP_EOL, $logins).PHP_EOL);
                if (! $created) {
                    throw new RuntimeException('Could not store local test credentials.');
                }
            });
        } catch (\Throwable $error) {
            if ($created) {
                $disk->delete($path);
            }
            throw $error;
        }
        $this->info('Local test roles saved. See storage/app/private/simobi-demo-login.txt.');

        return self::SUCCESS;
    }
}
