<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roster_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('document_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->string('nik');
            $table->string('name');
            $table->string('branch');
            $table->string('period', 7);
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedBigInteger('total');
            $table->json('source');
            $table->string('fingerprint', 64);
            $table->unique(['company_id', 'fingerprint']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['roster_plans'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
