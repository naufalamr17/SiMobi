<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budgets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('period', 7);
            $table->string('category');
            $table->unsignedInteger('count');
            $table->unsignedBigInteger('amount');
            $table->string('reason', 500);
            $table->boolean('void')->default(false);
            $table->timestamps();
            $table->index(['company_id', 'period']);
        });
    }

    public function down(): void
    {
        foreach (['budgets'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
