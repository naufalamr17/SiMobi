<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->json('role_matrix')->nullable();
        });
        Schema::table('memberships', function (Blueprint $table): void {
            $table->string('role', 32)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('memberships', function (Blueprint $table): void {
            $table->dropColumn('role');
        });
        Schema::table('companies', function (Blueprint $table): void {
            $table->dropColumn('role_matrix');
        });
    }
};
