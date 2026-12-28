<?php

use Illuminate\Support\Facades\Mail;

test('the email test prompts for one recipient and uses the configured mailer', function (): void {
    config(['mail.default' => 'array']);

    $this->artisan('simobi:test-email')
        ->expectsQuestion('Masukkan alamat email tujuan', '  tester@example.com  ')
        ->expectsOutputToContain('hanya disimpan di memori')
        ->assertSuccessful();

    $messages = Mail::mailer()->getSymfonyTransport()->messages();
    expect($messages)->toHaveCount(1);
    $message = $messages->first()->getOriginalMessage();
    expect($message->getTo())->toHaveCount(1)
        ->and($message->getTo()[0]->getAddress())->toBe('tester@example.com')
        ->and($message->getSubject())->toBe('SiMobi - Tes email');
});

test('the email test rejects invalid input before sending', function (string $email): void {
    Mail::shouldReceive('raw')->never();

    $this->artisan('simobi:test-email')
        ->expectsQuestion('Masukkan alamat email tujuan', $email)
        ->expectsOutputToContain('alamat email yang valid')
        ->assertFailed();
})->with(['', 'invalid', 'a@example.com,b@example.com']);

test('the email test reports a delivery failure without exposing transport details', function (): void {
    Mail::shouldReceive('raw')->once()->andThrow(new RuntimeException('private transport details'));

    $this->artisan('simobi:test-email')
        ->expectsQuestion('Masukkan alamat email tujuan', 'tester@example.com')
        ->expectsOutputToContain('Pengiriman gagal')
        ->doesntExpectOutputToContain('private transport details')
        ->assertFailed();
});
