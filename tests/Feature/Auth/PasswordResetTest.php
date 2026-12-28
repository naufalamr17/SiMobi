<?php

use App\Models\User;
use Illuminate\Support\Facades\Notification;

test('the forgot password page returns 404', function (): void {
    $this->get('/forgot-password')->assertNotFound();
});

test('password reset link requests return 404 without sending email', function (): void {
    $user = User::factory()->create();
    Notification::fake();

    $this->post('/forgot-password', ['email' => $user->email])->assertNotFound();

    Notification::assertNothingSent();
});

test('old password reset links return 404', function (): void {
    $this->get('/reset-password/old-token')->assertNotFound();
});

test('password reset submissions return 404 without changing credentials', function (): void {
    $user = User::factory()->create();
    $hash = $user->password;

    $this->post('/reset-password', [
        'token' => 'old-token',
        'email' => $user->email,
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ])->assertNotFound();

    expect($user->refresh()->password)->toBe($hash);
});
