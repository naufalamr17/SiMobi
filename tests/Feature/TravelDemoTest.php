<?php

use App\Models\User;
use Database\Seeders\SiMobiDemoSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

test('local workflow setup retains the existing login and refuses a second batch', function (): void {
    $disk = Storage::fake('local');
    $admin = User::factory()->create();
    $hash = $admin->password;
    $this->artisan('simobi:demo', ['admin' => $admin->id])->assertSuccessful();
    $disk->assertExists('simobi-demo-login.txt');
    $this->assertDatabaseCount('users', 4);
    $this->assertDatabaseCount('memberships', 8);
    $this->assertDatabaseHas('companies', ['code' => 'EMAS', 'status' => 'active']);
    $this->assertDatabaseHas('companies', ['code' => 'MLP', 'status' => 'active']);
    expect($admin->refresh()->password)->toBe($hash);
    $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('User management')->assertSee('EMAS');
    $this->artisan('simobi:demo', ['admin' => $admin->id])->assertFailed();
    $this->assertDatabaseCount('employees', 8);
});

it('seeds five named roles, two active companies and reviewable trips without replacing accounts', function (): void {
    $disk = Storage::fake('local');
    $this->seed(SiMobiDemoSeeder::class);
    $disk->assertExists('simobi-demo-login.txt');
    $logins = $disk->get('simobi-demo-login.txt');
    $this->assertDatabaseCount('users', 5);
    $this->assertDatabaseCount('memberships', 10);
    $this->assertDatabaseCount('employees', 10);
    $this->assertDatabaseCount('travel_rules', 2);
    $this->assertDatabaseCount('trips', 2);
    $this->assertDatabaseCount('documents', 4);
    foreach (['Administrator', 'Creator', 'Approver', 'User', 'Operations'] as $role) {
        expect(DB::table('memberships')->where('role', $role)->count())->toBe(2);
    }
    $this->seed(SiMobiDemoSeeder::class);
    $this->assertDatabaseCount('users', 5);
    expect($disk->get('simobi-demo-login.txt'))->toBe($logins);
    foreach (explode(PHP_EOL, trim($logins)) as $login) {
        [$email, $password] = explode('    ', $login);
        $this->post('/login', compact('email', 'password'))->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertOk();
        $this->post('/logout')->assertRedirect();
    }
    $reviewer = User::whereEmail('reviewer@simobi.example.invalid')->firstOrFail();
    $this->actingAs($reviewer)->get('/tasks?status=pending')->assertOk()->assertSee('Demo Creator')->assertSee('EMAS')->assertSee('MLP');
    $this->post('/tasks/'.fixtureKey('documents'), ['decision' => 'approve', 'revision' => 1])->assertRedirect();
    foreach (['creator', 'admin'] as $account) {
        $user = User::whereEmail($account.'@simobi.example.invalid')->firstOrFail();
        $this->assertDatabaseHas('travel_notices', ['user_id' => $user->id, 'event' => 'STPD approval complete']);
    }
});

it('skips demo accounts in production and preserves an existing directory', function (): void {
    Storage::fake('local');
    app()->detectEnvironment(fn () => 'production');
    $this->artisan('db:seed', ['--force' => true])->assertSuccessful();
    $this->assertDatabaseCount('users', 0);
    app()->detectEnvironment(fn () => 'testing');
    $user = User::factory()->create();
    $this->seed();
    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseHas('users', ['id' => $user->id]);
    Storage::disk('local')->assertMissing('simobi-demo-login.txt');
});
