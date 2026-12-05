<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agency_invitations', function (Blueprint $table) {
            $table->string('token_purpose', 30)->nullable();
            $table->string('authority_hash', 64)->nullable();
            $table->timestamp('transport_accepted_at')->nullable();
        });
        Schema::table('password_reset_tokens', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('purpose', 30)->default('password_reset');
            $table->string('delivery_status', 30)->default('simulated');
            $table->timestamp('transport_accepted_at')->nullable();
        });
        Schema::create('identity_email_verifications', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained('users')->restrictOnDelete();
            $table->string('email_hash', 64);
            $table->string('token_hash', 64);
            $table->timestamp('expires_at');
            $table->timestamp('created_at');
            $table->string('delivery_status', 30)->default('simulated');
            $table->timestamp('transport_accepted_at')->nullable();
        });
        Schema::table('identity_audit_events', function (Blueprint $table) {
            $table->uuid('agency_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Identity lifecycle rollback requires separately reviewed recovery authorization.');
    }
};
