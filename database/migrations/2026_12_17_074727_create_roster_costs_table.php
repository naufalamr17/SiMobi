<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roster_costs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('roster_id')->constrained('documents')->restrictOnDelete();
            $table->string('direction', 10);
            $table->foreignId('ticket_id')->nullable()->unique()->constrained('documents')->restrictOnDelete();
            $table->date('departure')->nullable();
            $table->unsignedBigInteger('amount')->nullable();
            $table->string('reason', 500);
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unique(['roster_id', 'direction']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('roster_costs');
    }
};
