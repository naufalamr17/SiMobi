<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('decisions', fn (Blueprint $table) => $table->string('actor_name')->nullable());
        Schema::create('document_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('travel_rule_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('reference', 200);
            $table->string('stpd_hash', 64);
            $table->string('fpd_hash', 64);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_templates');
        Schema::table('decisions', fn (Blueprint $table) => $table->dropColumn('actor_name'));
    }
};
