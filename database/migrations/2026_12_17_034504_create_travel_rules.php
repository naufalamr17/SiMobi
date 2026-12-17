<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('companies')->where('code', 'KES')->where('legal_name', 'PT Kembar Emas Sultra')->update(['code' => 'EMAS', 'name' => 'EMAS']);
        Schema::create('travel_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->date('effective');
            $table->boolean('published');
            $table->json('settings');
            $table->timestamps();
            $table->index(['company_id', 'published', 'effective']);
        });
    }

    public function down(): void
    {
        foreach (['travel_rules'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
