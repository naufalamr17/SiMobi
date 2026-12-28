<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing']) || DB::table('users')->exists() || DB::table('memberships')->exists()) {
            return;
        }

        $this->call(DashboardDemoSeeder::class);
    }
}
