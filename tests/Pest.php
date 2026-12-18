<?php

use App\Models\User;
use App\Repositories\Directory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function fixtureKey(string $table, int $number = 1): string
{
    return DB::table($table)->orderBy('id')->offset($number - 1)->value('id') ?? throw new RuntimeException("Missing $table fixture $number");
}

function staffMember(int|string $company, array $permissions, ?User $user = null): User
{
    $user ??= User::factory()->create();
    $company = is_int($company) ? fixtureKey('companies', $company) : $company;
    $directory = app(Directory::class);
    $employee = $directory->save('employees', [
        'company_id' => $company, 'nik' => '00'.User::where('id', '<=', $user->id)->count(), 'name' => $user->name, 'grade' => 'A', 'branch' => 'HO',
        'organization' => 'Test', 'position' => 'Staff', 'poh' => 'Kendari', 'phone' => '+6281234567890',
    ]);
    $directory->provision($user, $directory->company($company), $employee, $permissions, ['HO'], true);

    return $user;
}

function sampleRules(string $reviewer): array
{
    return [
        'action' => 'publish', 'reason' => 'QA', 'effective' => now('Asia/Jakarta')->toDateString(), 'region' => 'J', 'prefix' => 'MLP', 'sequence' => 1,
        'threshold' => 1000000, 'external' => 'both', 'backup' => 'backup@example.org', 'digest' => '08:00',
        'rates' => [['grade' => 'A', 'branch' => '*', 'poh' => '*', 'pocket' => 50000, 'meal' => 120000, 'roster' => 50000]],
        'routes' => array_fill_keys(['STPD', 'FPD', 'Flight', 'Rail', 'High'], [$reviewer]),
    ];
}
function assignedTicket(User $owner, User $actor, int|string $company = 1): string
{
    $directory = app(Directory::class);
    $company = is_int($company) ? fixtureKey('companies', $company) : $company;
    $trip = $directory->save('trips', ['company_id' => $company, 'user_id' => $owner->id, 'status' => 'submitted', 'payload' => '{"purpose":"Trial"}', 'reason' => 'PerDin', 'departure' => '2027-01-01']);

    return $directory->save('documents', [
        'trip_id' => $trip, 'type' => 'Rail', 'branch' => 'HO', 'participant' => fake()->uuid(), 'traveler' => 'Passenger',
        'departure' => '2027-01-01', 'amount' => 5000, 'snapshot' => '{"person":{"name":"Passenger"},"leg":{}}', 'assignee' => $actor->id, 'route' => json_encode([$actor->id]),
    ]);
}
