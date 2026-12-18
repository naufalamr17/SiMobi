<?php

use App\Models\User;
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
