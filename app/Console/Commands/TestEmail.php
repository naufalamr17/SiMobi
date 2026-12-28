<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Throwable;

class TestEmail extends Command
{
    protected $signature = 'simobi:test-email';

    protected $description = 'Kirim satu email tes menggunakan mailer SiMobi';

    public function handle(): int
    {
        $email = trim((string) $this->ask('Masukkan alamat email tujuan'));
        if (Validator::make(['email' => $email], ['email' => 'required|email:rfc|max:254'])->fails()) {
            $this->error('Masukkan satu alamat email yang valid.');

            return self::FAILURE;
        }

        $mailer = config('mail.default');
        $this->line("Mailer aktif ($mailer)");

        try {
            $sent = Mail::raw('Ini adalah email tes dari SiMobi.', function (Message $message) use ($email): void {
                $message->to($email)->subject('SiMobi - Tes email');
            });
        } catch (Throwable $exception) {
            $this->error('Pengiriman gagal ('.$exception::class.'). Periksa konfigurasi mailer dan koneksi server email.');

            return self::FAILURE;
        }

        if ($sent === null) {
            $this->error('Pengiriman email dibatalkan.');

            return self::FAILURE;
        }

        $this->info(match (config("mail.mailers.$mailer.transport")) {
            'log' => 'Email tes hanya dicatat di log aplikasi.',
            'array' => 'Email tes hanya disimpan di memori.',
            default => "Email tes untuk $email berhasil diserahkan ke layanan email.",
        });

        return self::SUCCESS;
    }
}
