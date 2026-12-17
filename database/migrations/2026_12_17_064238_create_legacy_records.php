<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('source', 48);
            $table->string('source_table', 64);
            $table->string('source_key', 64);
            $table->string('digest', 64);
            $table->longText('payload');
            $table->string('issue')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'source', 'source_table', 'source_key'], 'legacy_source_identity');
        });
    }

    public function down(): void
    {
        foreach (['legacy_records'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
