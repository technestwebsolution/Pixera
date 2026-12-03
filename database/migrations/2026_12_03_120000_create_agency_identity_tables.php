<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agencies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 160);
            $table->string('phone', 32)->nullable();
            $table->enum('status', ['active', 'suspended'])->default('active');
            $table->timestamps();
        });
        Schema::create('agency_memberships', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('agency_id')->constrained('agencies')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->enum('status', ['active', 'suspended', 'removed'])->default('active');
            $table->timestamps();
            $table->unique(['agency_id', 'user_id'], 'agency_memberships_agency_user_unique');
            $table->unique(['agency_id', 'id'], 'agency_memberships_scoped_id_unique');
            $table->index(['user_id', 'status'], 'agency_memberships_user_status_index');
        });
        Schema::create('agency_roles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('agency_id')->constrained('agencies')->restrictOnDelete();
            $table->string('name', 100);
            $table->string('description', 255)->nullable();
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->boolean('is_initial_admin')->default(false);
            $table->timestamps();
            $table->unique(['agency_id', 'id'], 'agency_roles_scoped_id_unique');
            $table->unique(['agency_id', 'name'], 'agency_roles_agency_name_unique');
        });
        Schema::create('permissions', function (Blueprint $table) {
            $table->string('key', 100)->primary();
            $table->string('description', 255);
        });
        Schema::create('agency_role_permissions', function (Blueprint $table) {
            $table->uuid('agency_id');
            $table->uuid('role_id');
            $table->string('permission_key', 100);
            $table->primary(['role_id', 'permission_key']);
            $table->foreign(['agency_id', 'role_id'], 'role_permissions_scoped_role_fk')->references(['agency_id', 'id'])->on('agency_roles')->restrictOnDelete();
            $table->foreign('permission_key')->references('key')->on('permissions')->restrictOnDelete();
        });
        Schema::create('agency_membership_roles', function (Blueprint $table) {
            $table->uuid('agency_id');
            $table->uuid('membership_id');
            $table->uuid('role_id');
            $table->primary(['membership_id', 'role_id']);
            $table->foreign(['agency_id', 'membership_id'], 'membership_roles_scoped_member_fk')->references(['agency_id', 'id'])->on('agency_memberships')->restrictOnDelete();
            $table->foreign(['agency_id', 'role_id'], 'membership_roles_scoped_role_fk')->references(['agency_id', 'id'])->on('agency_roles')->restrictOnDelete();
        });
        Schema::create('identity_audit_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('agency_id')->constrained('agencies')->restrictOnDelete();
            $table->foreignId('actor_user_id')->constrained('users')->restrictOnDelete();
            $table->string('event', 100);
            $table->timestamps();
            $table->index(['agency_id', 'created_at'], 'identity_audit_agency_created_index');
        });
    }

    public function down(): void
    {
        // Destructive rollback: never run against populated/shared data without separate approval.
        Schema::dropIfExists('identity_audit_events');
        Schema::dropIfExists('agency_membership_roles');
        Schema::dropIfExists('agency_role_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('agency_roles');
        Schema::dropIfExists('agency_memberships');
        Schema::dropIfExists('agencies');
    }
};
