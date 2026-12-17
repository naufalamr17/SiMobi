<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table): void {
            $table->string('ticket')->nullable();
            $table->unsignedBigInteger('actual_price')->nullable();
            $table->json('actual')->nullable();
        });
        Schema::create('decisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->integer('revision');
            $table->integer('stage');
            $table->string('decision');
            $table->text('remarks')->nullable();
            $table->text('detail')->nullable();
            $table->unique(['document_id', 'revision']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::table('documents', fn (Blueprint $table) => $table->dropColumn(['ticket', 'actual_price', 'actual']));
        foreach (['decisions'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
