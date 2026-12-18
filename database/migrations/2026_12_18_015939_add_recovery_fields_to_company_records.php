<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['memberships', 'employees', 'trips', 'roster_plans'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->softDeletes());
        }
        Schema::table('audits', function (Blueprint $table): void {
            $table->longText('details')->change();
            $table->string('subject', 40)->nullable();
            $table->unsignedBigInteger('record_id')->nullable();
            $table->foreignId('reverses')->nullable()->unique()->constrained('audits')->restrictOnDelete();
            $table->index(['company_id', 'subject', 'record_id']);
        });
    }

    public function down(): void
    {
        foreach (['memberships', 'employees', 'trips', 'roster_plans'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropSoftDeletes());
        }
        Schema::table('audits', function (Blueprint $table): void {
            $table->dropIndex(['company_id', 'subject', 'record_id']);
            $table->dropUnique(['reverses']);
            $table->dropConstrainedForeignId('reverses');
            $table->dropColumn(['subject', 'record_id']);
        });
    }
};
