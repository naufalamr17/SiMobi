<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('change_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('reviewer')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('trip_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('previous')->nullable()->constrained('change_requests')->restrictOnDelete();
            $table->integer('revision');
            $table->text('reason');
            $table->text('explanation')->nullable();
            $table->longText('original');
            $table->longText('proposed');
            $table->string('status')->default('pending');
            $table->boolean('unassigned')->default(false);
            $table->timestamps();
            $table->index(['company_id', 'status']);
        });
    }

    public function down(): void
    {
        foreach (['change_requests'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
