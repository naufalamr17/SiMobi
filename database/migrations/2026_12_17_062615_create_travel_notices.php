<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('travel_notices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('event');
            $table->string('fingerprint', 64)->unique();
            $table->text('payload');
            $table->string('state')->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('available_at');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['closed_at', 'available_at']);
        });
    }

    public function down(): void
    {
        foreach (['travel_notices'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
