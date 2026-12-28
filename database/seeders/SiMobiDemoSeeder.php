<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class SiMobiDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        if (DB::table('memberships')->exists() || DB::table('users')->exists()) {
            $this->command?->warn('Existing accounts found. Demo seeding skipped.');

            return;
        }

        $status = Artisan::call('simobi:demo');
        $message = trim(Artisan::output());
        if ($status !== 0) {
            throw new RuntimeException($message ?: 'Could not prepare SiMobi demo data.');
        }

        $this->command?->info($message);
    }
}
