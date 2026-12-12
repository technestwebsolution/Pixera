<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('identity_status', ['active', 'pending_activation'])->default('active');
        });
        Schema::table('agencies', function (Blueprint $table) {
            $table->string('logo_path')->nullable();
            $table->string('contact_email', 254)->nullable();
            $table->string('address_line_1', 200)->nullable();
            $table->string('address_line_2', 200)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('region', 100)->nullable();
            $table->string('postal_code', 32)->nullable();
            $table->string('country', 100)->nullable();
            $table->string('timezone', 100)->default('UTC');
            $table->string('currency', 3)->nullable();
        });
        Schema::table('agency_memberships', function (Blueprint $table) {
            $table->string('display_name', 160)->nullable();
            $table->string('contact_phone', 32)->nullable();
            $table->enum('onboarding_status', ['ready', 'pending_activation'])->default('ready');
        });
        Schema::table('agency_roles', function (Blueprint $table) {
            $table->string('template_key', 50)->nullable();
            $table->unique(['agency_id', 'template_key'], 'agency_roles_template_unique');
        });
        Schema::table('identity_audit_events', function (Blueprint $table) {
            $table->unsignedBigInteger('actor_user_id')->nullable()->change();
            $table->string('actor_kind', 30)->default('user');
            $table->string('target_type', 80)->nullable();
            $table->string('target_reference', 128)->nullable();
            $table->json('changes')->nullable();
        });
        Schema::create('agency_invitations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('agency_id')->constrained('agencies')->restrictOnDelete();
            $table->foreignId('inviter_user_id')->constrained('users')->restrictOnDelete();
            $table->uuid('inviter_membership_id');
            $table->foreign(['agency_id', 'inviter_membership_id'], 'invitations_scoped_inviter_fk')->references(['agency_id', 'id'])->on('agency_memberships')->restrictOnDelete();
            $table->foreignId('intended_user_id')->constrained('users')->restrictOnDelete();
            $table->uuid('membership_id')->nullable();
            $table->foreign(['agency_id', 'membership_id'], 'invitations_scoped_member_fk')->references(['agency_id', 'id'])->on('agency_memberships')->restrictOnDelete();
            $table->string('recipient_name', 160);
            $table->string('recipient_email', 254);
            $table->string('contact_phone', 32)->nullable();
            $table->enum('onboarding_kind', ['new_identity', 'existing_identity']);
            $table->enum('status', ['pending', 'accepted', 'revoked'])->default('pending');
            $table->string('token_hash', 64);
            $table->json('permission_snapshot');
            $table->string('delivery_status', 30)->default('simulated');
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('local_proof_authorized_at')->nullable();
            $table->timestamps();
            $table->unique(['agency_id', 'id'], 'invitations_scoped_id_unique');
            $table->index(['agency_id', 'status', 'expires_at'], 'invitations_agency_status_expiry_index');
        });
        Schema::create('agency_invitation_roles', function (Blueprint $table) {
            $table->uuid('agency_id');
            $table->uuid('invitation_id');
            $table->uuid('role_id');
            $table->primary(['invitation_id', 'role_id']);
            $table->foreign(['agency_id', 'invitation_id'], 'invitation_roles_scoped_invitation_fk')->references(['agency_id', 'id'])->on('agency_invitations')->restrictOnDelete();
            $table->foreign(['agency_id', 'role_id'], 'invitation_roles_scoped_role_fk')->references(['agency_id', 'id'])->on('agency_roles')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        // A data-bearing rollback requires separate approval; use a reviewed forward fix instead.
        throw new RuntimeException('Administration rollback requires an explicitly reviewed recovery procedure.');
    }
};
