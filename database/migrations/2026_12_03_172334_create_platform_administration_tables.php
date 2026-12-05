<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_controls', function (Blueprint $t) {
            $t->unsignedTinyInteger('id')->primary();
            $t->boolean('bootstrap_completed')->default(false);
            $t->string('display_name', 160)->default('Pixera');
            $t->string('support_email', 254)->nullable();
            $t->string('support_phone', 32)->nullable();
            $t->string('default_timezone', 100)->default('UTC');
            $t->string('default_currency', 3)->default('INR');
            $t->timestamps();
        });
        DB::table('platform_controls')->insert(['id' => 1, 'bootstrap_completed' => false, 'created_at' => now(), 'updated_at' => now()]);
        Schema::create('platform_administrators', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $t->enum('status', ['active', 'inactive', 'revoked'])->default('active');
            $t->string('provisioned_via', 40);
            $t->timestamp('revoked_at')->nullable();
            $t->timestamps();
        });
        Schema::create('platform_admin_permissions', function (Blueprint $t) {
            $t->foreignId('administrator_id')->constrained('platform_administrators')->restrictOnDelete();
            $t->enum('permission', ['platform.dashboard.view', 'platform.agencies.view', 'platform.agencies.update', 'platform.agencies.suspend', 'platform.agencies.reactivate', 'platform.memberships.view', 'platform.memberships.update', 'platform.memberships.status', 'platform.memberships.roles', 'platform.audit.view', 'platform.settings.view', 'platform.settings.update']);
            $t->primary(['administrator_id', 'permission'], 'platform_admin_permission_primary');
        });
        Schema::create('platform_audit_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('actor_user_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('administrator_id')->constrained('platform_administrators')->restrictOnDelete();
            $t->string('actor_context', 30);
            $t->string('event', 100)->index();
            $t->string('target_type', 40);
            $t->string('target_reference', 128);
            $t->foreignUuid('agency_id')->nullable()->constrained('agencies')->restrictOnDelete();
            $t->json('changes');
            $t->timestamp('created_at')->index();
            $t->index(['agency_id', 'created_at'], 'platform_audit_agency_time');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Use approved recovery or a reviewed forward fix; automatic destructive rollback is disabled.');
    }
};
