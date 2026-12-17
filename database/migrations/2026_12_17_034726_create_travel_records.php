<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trips', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('travel_rule_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedInteger('revision')->default(0);
            $table->string('status')->default('draft');
            $table->string('reason')->nullable();
            $table->date('departure')->nullable();
            $table->string('destination')->nullable();
            $table->json('payload');
            $table->json('numbers')->nullable();
            $table->unsignedBigInteger('planned')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'company_id', 'status']);
        });
        Schema::create('documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('trip_id')->constrained()->restrictOnDelete();
            $table->uuid('participant');
            $table->uuid('leg')->nullable();
            $table->string('type');
            $table->string('branch');
            $table->string('traveler');
            $table->string('nik')->nullable();
            $table->date('departure');
            $table->string('status')->default('pending');
            $table->unsignedInteger('stage')->default(0);
            $table->unsignedInteger('revision')->default(1);
            $table->json('route');
            $table->foreignId('assignee')->nullable()->constrained('users')->restrictOnDelete();
            $table->json('snapshot');
            $table->unsignedBigInteger('amount');
            $table->timestamps();
            $table->index(['assignee', 'status']);
        });
        Schema::create('proofs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('trip_id')->constrained()->restrictOnDelete();
            $table->uuid('leg');
            $table->string('path');
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('sequences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('region');
            $table->string('type');
            $table->integer('year');
            $table->unsignedInteger('last');
            $table->unique(['company_id', 'region', 'type', 'year']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['sequences', 'proofs', 'documents', 'trips'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
