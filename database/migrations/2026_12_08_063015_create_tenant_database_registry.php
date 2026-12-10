<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_databases', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('agency_id')->unique()->constrained('agencies')->restrictOnDelete();
            $table->string('database_name', 63)->unique();
            $table->string('placement', 40);
            $table->uuid('secret_reference')->unique();
            $table->string('status', 24)->default('pending');
            $table->unsignedInteger('schema_version')->default(0);
            $table->unsignedBigInteger('generation')->default(1);
            $table->string('health', 24)->default('unknown');
            $table->string('initial_fingerprint', 64)->nullable();
            $table->timestampTz('legacy_imported_at')->nullable();
            $table->string('failure_code', 80)->nullable();
            $table->timestampTz('provisioned_at')->nullable();
            $table->timestampTz('migrated_at')->nullable();
            $table->timestampTz('verified_at')->nullable();
            $table->uuid('last_backup_reference')->nullable();
            $table->timestampTz('last_backup_at')->nullable();
            $table->timestampsTz();
        });
        Schema::create('tenant_provisioning_operations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->unique()->constrained('tenant_databases')->restrictOnDelete();
            $table->string('status', 24)->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->uuid('lease_token')->nullable();
            $table->timestampTz('lease_expires_at')->nullable();
            $table->string('failure_code', 80)->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Tenant registry history requires reviewed forward recovery.');
    }
};
