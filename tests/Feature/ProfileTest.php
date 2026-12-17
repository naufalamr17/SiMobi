<?php

use App\Models\User;

test('profile displays provisioned identity', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user)->get('/profile')->assertOk()->assertSee($user->email);
});

test('staff cannot edit account identity directly', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user)->patch('/profile', ['name' => 'Changed', 'email' => 'test@example.org'])->assertStatus(405);
    expect($user->fresh()->email)->toBe($user->email);
});

test('verified email stays bound to the account', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user)->patch('/profile', ['email' => $user->email])->assertStatus(405);
    expect($user->fresh()->email_verified_at)->not->toBeNull();
});

test('staff cannot erase accounts with a valid password', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user)->delete('/profile', ['password' => 'password'])->assertStatus(405);
    $this->assertModelExists($user);
});

test('staff cannot erase accounts with an invalid password', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user)->delete('/profile', ['password' => 'wrong'])->assertStatus(405);
    $this->assertModelExists($user);
});
