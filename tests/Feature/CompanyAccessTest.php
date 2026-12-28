<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

test('new staff without a Microsoft identity can sign in with the initial password', function (): void {
    $email = 'staff@example.org';
    $password = 'test-unique-password';

    $this->artisan('simobi:staff', compact('email') + ['company' => 'MLP', '--name' => 'Staff', '--branch' => ['*']])
        ->expectsQuestion('Initial password (12–72 characters)', $password)
        ->assertSuccessful();

    expect(Hash::check($password, User::whereEmail($email)->firstOrFail()->password))->toBeTrue();
});

test('disabled accounts lose login and session access', function (): void {
    $user = User::factory()->create(['active' => false]);
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
    $this->actingAs($user)->get('/dashboard')->assertForbidden();
});

test('administrators see assigned companies only and creation needs a separate grant', function (): void {
    $user = User::factory()->create();
    $this->artisan('simobi:staff', ['email' => $user->email, 'company' => 'MLP', '--permission' => ['admin'], '--branch' => ['*']])->assertSuccessful();
    $this->actingAs($user->refresh())->get('/companies')->assertOk()->assertSee('Makmur')->assertDontSee('Kembar');
    $this->post('/companies', ['name' => 'New', 'legal_name' => 'New', 'code' => 'NEW', 'timezone' => 'UTC'])->assertForbidden();
    $this->get('/companies/'.fixtureKey('companies', 1).'/employees')->assertForbidden();
    $this->get('/dashboard')->assertOk();
    $this->assertDatabaseCount('companies', 2);
});
