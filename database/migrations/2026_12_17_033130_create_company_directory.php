<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('active')->default(true);
            $table->boolean('can_create_company')->default(false);
            $table->string('microsoft_identity')->nullable()->unique();
        });
        Schema::create('companies', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 15)->unique();
            $table->string('name');
            $table->string('legal_name');
            $table->string('timezone')->default('Asia/Jakarta');
            $table->string('status')->default('draft');
            $table->date('starts')->nullable();
            $table->date('ends')->nullable();
            $table->string('logo')->nullable();
            $table->timestamps();
        });
        foreach (['MLP' => 'PT Makmur Lestari Primatama', 'KES' => 'PT Kembar Emas Sultra'] as $code => $name) {
            DB::table('companies')->insert(['code' => $code, 'name' => $code, 'legal_name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        }
        Schema::create('employees', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            foreach (['nik', 'name', 'branch', 'position', 'organization', 'grade', 'phone'] as $field) {
                $table->string($field);
            }
            $table->string('poh')->nullable();
            $table->string('accommodation')->nullable();
            $table->boolean('active')->default(true);
            $table->unsignedInteger('revision')->default(1);
            $table->unique(['company_id', 'nik']);
            $table->unique(['company_id', 'id']);
            $table->timestamps();
        });
        Schema::create('memberships', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('employee_id')->nullable()->unique();
            $table->foreign(['company_id', 'employee_id'])->references(['company_id', 'id'])->on('employees')->restrictOnDelete();
            $table->json('permissions');
            $table->json('branches');
            $table->boolean('active')->default(true);
            $table->unique(['user_id', 'company_id']);
            $table->timestamps();
        });
        Schema::create('audits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('event');
            $table->text('details');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['audits', 'memberships', 'employees', 'companies'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['microsoft_identity']);
            $table->dropColumn(['active', 'can_create_company', 'microsoft_identity']);
        });
    }
};
