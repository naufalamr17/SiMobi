<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table): void {
            $table->foreignId('parent_id')->nullable()->constrained('documents')->restrictOnDelete();
            $table->string('link_type')->nullable();
            $table->string('ticket_reason')->nullable();
            $table->string('link_reason', 500)->nullable();
            $table->boolean('is_return')->default(false);
            $table->unique(['parent_id', 'link_type']);
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table): void {
            $table->dropForeign(['parent_id']);
            $table->dropUnique(['parent_id', 'link_type']);
            $table->dropColumn(['parent_id', 'link_type', 'ticket_reason', 'link_reason', 'is_return']);
        });
    }
};
