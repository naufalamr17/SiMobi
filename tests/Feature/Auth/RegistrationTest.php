<?php

test('public registration screen is closed', function (): void {
    $this->get('/register')->assertNotFound();
});

test('public users cannot provision accounts', function (): void {
    $this->post('/register', ['email' => 'test@example.com'])->assertNotFound();
    $this->assertGuest();
    $this->assertDatabaseCount('users', 0);
});
