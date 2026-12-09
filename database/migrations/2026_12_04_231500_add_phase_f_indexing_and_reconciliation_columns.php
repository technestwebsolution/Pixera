<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('galleries', function (Blueprint $table): void {
            $table->boolean('biometric_indexing_authorized')->default(false)->after('face_recognition_enabled');
            $table->boolean('face_indexing_paused')->default(false)->after('biometric_indexing_authorized');
            $table->string('face_indexing_paused_reason', 64)->nullable()->after('face_indexing_paused');
            $table->timestamp('face_indexing_paused_at')->nullable()->after('face_indexing_paused_reason');
            $table->unsignedInteger('face_index_limit')->nullable()->after('face_indexing_paused_at');
        });

        Schema::table('face_collections', function (Blueprint $table): void {
            $table->timestamp('provider_verified_at')->nullable()->after('last_verified_zero_at');
        });

        Schema::table('face_asset_index_states', function (Blueprint $table): void {
            $table->string('operation_id', 64)->nullable()->after('provider_photo_id');
            $table->string('idempotency_key', 128)->nullable()->after('operation_id');
            $table->unsignedInteger('indexed_face_count')->default(0)->after('faces_detected_count');
            $table->unsignedInteger('rejected_face_count')->default(0)->after('indexed_face_count');
            $table->string('model_version', 64)->nullable()->after('rejected_face_count');
            $table->unsignedInteger('attempts')->default(0)->after('last_error_code');
            $table->string('claimed_by', 128)->nullable()->after('attempts');
            $table->string('claim_token', 64)->nullable()->after('claimed_by');
            $table->unsignedInteger('claim_generation')->default(0)->after('claim_token');
            $table->timestamp('lease_expires_at')->nullable()->after('claim_generation');
            $table->timestamp('last_attempted_at')->nullable()->after('lease_expires_at');
            $table->timestamp('reconciled_at')->nullable()->after('indexed_at');

            $table->unique(['agency_id', 'operation_id'], 'face_asset_index_states_operation_unique');
        });

        Schema::table('face_provider_usage_logs', function (Blueprint $table): void {
            $table->string('usage_state', 32)->default('confirmed')->after('http_status_band');
            $table->string('pricing_version', 48)->nullable()->after('usage_state');
            $table->unsignedBigInteger('provider_credits_remaining')->nullable()->after('pricing_version');
        });

        Schema::create('face_provider_concurrency_leases', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('provider', 64);
            $table->string('provider_account_namespace', 128);
            $table->string('pool', 32);
            $table->unsignedInteger('slot_number');
            $table->string('owner_token', 64)->nullable();
            $table->uuid('agency_id')->nullable();
            $table->uuid('work_intent_id')->nullable();
            $table->timestamp('leased_until')->nullable();
            $table->timestamps();

            $table->unique(
                ['provider', 'provider_account_namespace', 'pool', 'slot_number'],
                'face_provider_concurrency_leases_slot_unique',
            );
            $table->index(['provider', 'provider_account_namespace', 'leased_until'], 'face_provider_concurrency_leases_expiry_idx');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE face_asset_index_states DROP CONSTRAINT IF EXISTS face_asset_index_states_status_chk');
            DB::statement("ALTER TABLE face_asset_index_states ADD CONSTRAINT face_asset_index_states_status_chk CHECK (status IN ('pending', 'processing', 'indexed', 'no_faces', 'rejected_quality', 'failed', 'reconciliation_required', 'stale', 'deleted', 'excluded') AND asset_version >= 1 AND index_generation >= 1 AND faces_detected_count >= 0 AND indexed_face_count >= 0 AND rejected_face_count >= 0 AND attempts >= 0 AND claim_generation >= 0)");

            DB::statement("ALTER TABLE face_provider_usage_logs ADD CONSTRAINT face_provider_usage_logs_state_chk CHECK (usage_state IN ('reserved', 'confirmed', 'ambiguous', 'released'))");
            DB::statement('ALTER TABLE galleries ADD CONSTRAINT galleries_face_index_limit_chk CHECK (face_index_limit IS NULL OR face_index_limit >= 0)');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE galleries DROP CONSTRAINT IF EXISTS galleries_face_index_limit_chk');
            DB::statement('ALTER TABLE face_provider_usage_logs DROP CONSTRAINT IF EXISTS face_provider_usage_logs_state_chk');
            DB::statement('ALTER TABLE face_asset_index_states DROP CONSTRAINT IF EXISTS face_asset_index_states_status_chk');
            DB::statement("ALTER TABLE face_asset_index_states ADD CONSTRAINT face_asset_index_states_status_chk CHECK (status IN ('pending', 'processing', 'indexed', 'no_faces', 'failed', 'stale', 'deleted') AND asset_version >= 1 AND index_generation >= 1 AND faces_detected_count >= 0)");
        }

        Schema::dropIfExists('face_provider_concurrency_leases');

        Schema::table('face_provider_usage_logs', function (Blueprint $table): void {
            $table->dropColumn(['usage_state', 'pricing_version', 'provider_credits_remaining']);
        });

        Schema::table('face_asset_index_states', function (Blueprint $table): void {
            $table->dropUnique('face_asset_index_states_operation_unique');
            $table->dropColumn([
                'operation_id',
                'idempotency_key',
                'indexed_face_count',
                'rejected_face_count',
                'model_version',
                'attempts',
                'claimed_by',
                'claim_token',
                'claim_generation',
                'lease_expires_at',
                'last_attempted_at',
                'reconciled_at',
            ]);
        });

        Schema::table('face_collections', function (Blueprint $table): void {
            $table->dropColumn(['provider_verified_at']);
        });

        Schema::table('galleries', function (Blueprint $table): void {
            $table->dropColumn([
                'biometric_indexing_authorized',
                'face_indexing_paused',
                'face_indexing_paused_reason',
                'face_indexing_paused_at',
                'face_index_limit',
            ]);
        });
    }
};
