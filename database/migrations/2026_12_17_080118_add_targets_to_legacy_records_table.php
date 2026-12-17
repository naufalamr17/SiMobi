<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legacy_records', function (Blueprint $table): void {
            $table->string('target_table', 64)->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->longText('resolution')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('legacy_records', fn (Blueprint $table) => $table->dropColumn(['target_table', 'target_id', 'resolution']));
    }
};
