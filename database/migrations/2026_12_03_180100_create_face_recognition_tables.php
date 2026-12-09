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
        Schema::create('face_collections', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('agency_id');
            $table->uuid('gallery_id');
            $table->string('provider', 64);
            $table->string('provider_account_namespace', 128);
            $table->string('external_collection_id', 191);
            $table->unsignedInteger('index_generation')->default(1);
            $table->string('status', 32)->default('active');
            $table->string('deletion_phase', 32)->default('not_deleting');
            $table->string('deletion_mode', 32)->nullable();
            $table->unsignedInteger('indexed_photo_count')->default(0);
            $table->timestamp('last_verified_zero_at')->nullable();
            $table->timestamps();

            $table->unique(['agency_id', 'id'], 'face_collections_agency_id_unique');
            $table->unique(
                ['agency_id', 'gallery_id', 'provider', 'provider_account_namespace', 'id'],
                'face_collections_scoped_id_unique'
            );
            $table->unique(
                ['provider', 'provider_account_namespace', 'external_collection_id'],
                'face_collections_provider_external_unique'
            );
            $table->foreign(['agency_id', 'gallery_id'], 'face_collections_gallery_fk')
                ->references(['agency_id', 'id'])
                ->on('galleries')
                ->restrictOnDelete();
        });

        DB::statement(
            "CREATE UNIQUE INDEX face_collections_one_active_per_gallery_provider ON face_collections (agency_id, gallery_id, provider, provider_account_namespace) WHERE status IN ('creating', 'active')"
        );

        Schema::create('face_asset_index_states', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('agency_id');
            $table->uuid('gallery_id');
            $table->uuid('collection_id');
            $table->uuid('gallery_asset_id');
            $table->unsignedInteger('asset_version');
            $table->string('provider', 64);
            $table->string('provider_account_namespace', 128);
            $table->unsignedInteger('index_generation');
            $table->string('provider_photo_id', 191);
            $table->string('status', 32)->default('pending');
            $table->unsignedInteger('faces_detected_count')->default(0);
            $table->string('last_error_code', 64)->nullable();
            $table->timestamp('indexed_at')->nullable();
            $table->timestamps();

            $table->unique(['agency_id', 'id'], 'face_asset_index_states_agency_id_unique');
            $table->unique(
                ['agency_id', 'collection_id', 'gallery_asset_id', 'asset_version'],
                'face_asset_index_states_collection_asset_ver_unique'
            );
            $table->unique(
                ['provider', 'provider_account_namespace', 'provider_photo_id'],
                'face_asset_index_states_provider_photo_unique'
            );
            $table->index(['agency_id', 'gallery_id', 'status'], 'face_asset_index_states_gallery_status_idx');
            $table->foreign(
                ['agency_id', 'gallery_id', 'provider', 'provider_account_namespace', 'collection_id'],
                'face_asset_index_states_collection_fk'
            )
                ->references(['agency_id', 'gallery_id', 'provider', 'provider_account_namespace', 'id'])
                ->on('face_collections')
                ->restrictOnDelete();
            $table->foreign(['agency_id', 'gallery_id', 'gallery_asset_id'], 'face_asset_index_states_asset_fk')
                ->references(['agency_id', 'gallery_id', 'id'])
                ->on('gallery_assets')
                ->restrictOnDelete();
        });

        // SightRadar deletes indexed biometrics at photo granularity (DELETE /v1/collections/{id}/photos/{photoId});
        // point references are retained solely for provider diagnostic correlation when returned at index time.
        Schema::create('face_provider_references', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('agency_id');
            $table->uuid('index_state_id');
            $table->unsignedInteger('face_index');
            $table->string('provider_face_id', 191);
            $table->string('status', 32)->default('active');
            $table->timestamps();

            $table->unique(['agency_id', 'index_state_id', 'face_index'], 'face_provider_references_state_face_unique');
            $table->foreign(['agency_id', 'index_state_id'], 'face_provider_references_index_state_fk')
                ->references(['agency_id', 'id'])
                ->on('face_asset_index_states')
                ->restrictOnDelete();
        });

        Schema::create('biometric_consents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('agency_id');
            $table->uuid('gallery_id');
            $table->uuid('subject_id');
            $table->uuid('grant_id');
            $table->unsignedInteger('lifecycle_generation');
            $table->string('consent_version', 64);
            $table->string('status', 32)->default('granted');
            $table->string('ip_hash', 64)->nullable();
            $table->string('user_agent_digest', 64)->nullable();
            $table->timestamp('granted_at');
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->unique(['agency_id', 'id'], 'biometric_consents_agency_id_unique');
            $table->unique(
                ['agency_id', 'gallery_id', 'subject_id', 'grant_id', 'lifecycle_generation'],
                'biometric_consents_grant_gen_unique'
            );
            $table->foreign(['agency_id', 'gallery_id', 'subject_id', 'grant_id'], 'biometric_consents_grant_fk')
                ->references(['agency_id', 'gallery_id', 'subject_id', 'id'])
                ->on('gallery_grants')
                ->restrictOnDelete();
        });

        DB::statement(
            "CREATE UNIQUE INDEX biometric_consents_one_active_per_grant ON biometric_consents (agency_id, gallery_id, subject_id, grant_id) WHERE status = 'granted'"
        );

        Schema::create('temporary_selfies', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('agency_id');
            $table->uuid('gallery_id');
            $table->uuid('subject_id');
            $table->uuid('consent_id');
            $table->string('disk', 32)->default('local');
            $table->string('storage_path', 512);
            $table->string('mime_type', 127);
            $table->unsignedBigInteger('byte_size');
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->string('content_checksum', 128);
            $table->string('status', 32)->default('staged');
            $table->timestamp('expires_at');
            $table->timestamp('purged_at')->nullable();
            $table->timestamps();

            $table->unique(['agency_id', 'id'], 'temporary_selfies_agency_id_unique');
            $table->unique(['agency_id', 'gallery_id', 'subject_id', 'id'], 'temporary_selfies_scoped_id_unique');
            $table->foreign(['agency_id', 'gallery_id', 'subject_id'], 'temporary_selfies_subject_fk')
                ->references(['agency_id', 'gallery_id', 'id'])
                ->on('gallery_subjects')
                ->restrictOnDelete();
            $table->foreign(['agency_id', 'consent_id'], 'temporary_selfies_consent_fk')
                ->references(['agency_id', 'id'])
                ->on('biometric_consents')
                ->restrictOnDelete();
        });

        Schema::create('face_search_sessions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('agency_id');
            $table->uuid('gallery_id');
            $table->uuid('subject_id');
            $table->uuid('grant_id');
            $table->uuid('consent_id');
            $table->uuid('collection_id');
            $table->uuid('temporary_selfie_id')->nullable();
            $table->string('provider', 64);
            $table->string('provider_account_namespace', 128);
            $table->unsignedInteger('index_generation');
            $table->unsignedInteger('lifecycle_generation');
            $table->string('idempotency_key', 128);
            $table->string('status', 32)->default('queued');
            $table->string('reason', 48)->nullable();
            $table->unsignedInteger('match_count')->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['agency_id', 'id'], 'face_search_sessions_agency_id_unique');
            $table->unique(['agency_id', 'gallery_id', 'id'], 'face_search_sessions_agency_gallery_id_unique');
            $table->unique(
                ['agency_id', 'gallery_id', 'subject_id', 'idempotency_key'],
                'face_search_sessions_subject_idempotency_unique'
            );
            $table->foreign(['agency_id', 'gallery_id', 'subject_id', 'grant_id'], 'face_search_sessions_grant_fk')
                ->references(['agency_id', 'gallery_id', 'subject_id', 'id'])
                ->on('gallery_grants')
                ->restrictOnDelete();
            $table->foreign(['agency_id', 'consent_id'], 'face_search_sessions_consent_fk')
                ->references(['agency_id', 'id'])
                ->on('biometric_consents')
                ->restrictOnDelete();
            $table->foreign(
                ['agency_id', 'gallery_id', 'provider', 'provider_account_namespace', 'collection_id'],
                'face_search_sessions_collection_fk'
            )
                ->references(['agency_id', 'gallery_id', 'provider', 'provider_account_namespace', 'id'])
                ->on('face_collections')
                ->restrictOnDelete();
            $table->foreign(['agency_id', 'gallery_id', 'subject_id', 'temporary_selfie_id'], 'face_search_sessions_selfie_fk')
                ->references(['agency_id', 'gallery_id', 'subject_id', 'id'])
                ->on('temporary_selfies')
                ->restrictOnDelete();
        });

        Schema::create('face_search_matches', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('agency_id');
            $table->uuid('gallery_id');
            $table->uuid('search_session_id');
            $table->uuid('gallery_asset_id');
            $table->unsignedInteger('matched_asset_version');
            $table->decimal('similarity_score', 7, 4);
            $table->unsignedInteger('rank_order')->default(1);
            $table->timestamps();

            $table->unique(
                ['agency_id', 'search_session_id', 'gallery_asset_id'],
                'face_search_matches_session_asset_unique'
            );
            $table->index(['agency_id', 'search_session_id', 'rank_order'], 'face_search_matches_session_rank_idx');
            $table->foreign(['agency_id', 'gallery_id', 'search_session_id'], 'face_search_matches_session_fk')
                ->references(['agency_id', 'gallery_id', 'id'])
                ->on('face_search_sessions')
                ->restrictOnDelete();
            $table->foreign(['agency_id', 'gallery_id', 'gallery_asset_id'], 'face_search_matches_asset_fk')
                ->references(['agency_id', 'gallery_id', 'id'])
                ->on('gallery_assets')
                ->restrictOnDelete();
        });

        Schema::create('biometric_deletions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('agency_id');
            $table->uuid('gallery_id');
            $table->uuid('subject_id')->nullable();
            $table->uuid('grant_id')->nullable();
            $table->uuid('collection_id')->nullable();
            $table->string('scope', 32);
            $table->string('deletion_mode', 32)->default('immediate');
            $table->string('phase', 32)->default('deletion_pending');
            $table->unsignedInteger('fenced_lifecycle_generation');
            $table->unsignedInteger('fenced_index_generation')->nullable();
            $table->string('external_workflow_id', 191)->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->boolean('verified_zero')->default(false);
            $table->string('failure_code', 64)->nullable();
            $table->timestamp('requested_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['agency_id', 'id'], 'biometric_deletions_agency_id_unique');
            $table->index(['agency_id', 'gallery_id', 'phase'], 'biometric_deletions_gallery_phase_idx');
            $table->foreign(['agency_id', 'gallery_id'], 'biometric_deletions_gallery_fk')
                ->references(['agency_id', 'id'])
                ->on('galleries')
                ->restrictOnDelete();
            $table->foreign(['agency_id', 'gallery_id', 'subject_id'], 'biometric_deletions_subject_fk')
                ->references(['agency_id', 'gallery_id', 'id'])
                ->on('gallery_subjects')
                ->restrictOnDelete();
            $table->foreign(['agency_id', 'gallery_id', 'subject_id', 'grant_id'], 'biometric_deletions_grant_fk')
                ->references(['agency_id', 'gallery_id', 'subject_id', 'id'])
                ->on('gallery_grants')
                ->restrictOnDelete();
            $table->foreign(['agency_id', 'collection_id'], 'biometric_deletions_collection_fk')
                ->references(['agency_id', 'id'])
                ->on('face_collections')
                ->restrictOnDelete();
        });

        Schema::create('agency_face_quotas', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('agency_id');
            $table->string('provider', 64);
            $table->string('billing_period', 16);
            $table->unsignedBigInteger('monthly_index_limit')->default(0);
            $table->unsignedBigInteger('monthly_index_used')->default(0);
            $table->unsignedBigInteger('monthly_search_limit')->default(0);
            $table->unsignedBigInteger('monthly_search_used')->default(0);
            $table->unsignedBigInteger('monthly_credit_limit')->default(0);
            $table->unsignedBigInteger('monthly_credit_used')->default(0);
            $table->timestamps();

            $table->unique(['agency_id', 'provider', 'billing_period'], 'agency_face_quotas_period_unique');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
        });

        Schema::create('face_provider_usage_logs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('agency_id');
            $table->uuid('gallery_id')->nullable();
            $table->string('provider', 64);
            $table->string('provider_account_namespace', 128);
            $table->string('operation_type', 48);
            $table->string('idempotency_key', 128);
            $table->unsignedInteger('credits_used')->default(0);
            $table->unsignedBigInteger('estimated_micro_usd')->default(0);
            $table->string('http_status_band', 16)->default('2xx');
            $table->unsignedInteger('attempts')->default(1);
            $table->timestamp('recorded_at');
            $table->timestamps();

            $table->unique(
                ['agency_id', 'provider', 'operation_type', 'idempotency_key'],
                'face_provider_usage_logs_idempotency_unique'
            );
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->foreign(['agency_id', 'gallery_id'], 'face_provider_usage_logs_gallery_fk')
                ->references(['agency_id', 'id'])
                ->on('galleries')
                ->restrictOnDelete();
        });

        Schema::create('face_webhook_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('provider', 64);
            $table->string('provider_account_namespace', 128);
            $table->string('idempotency_key', 191);
            $table->string('event_type', 96);
            $table->string('payload_digest', 64);
            $table->string('status', 32)->default('received');
            $table->unsignedInteger('attempts')->default(1);
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->string('last_error_code', 64)->nullable();
            $table->timestamps();

            $table->unique(
                ['provider', 'provider_account_namespace', 'idempotency_key'],
                'face_webhook_events_idempotency_unique'
            );
            $table->index(['status', 'claimed_at'], 'face_webhook_events_claim_idx');
        });

        if (DB::getDriverName() === 'pgsql') {
            $this->applyPostgresChecks();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('face_webhook_events');
        Schema::dropIfExists('face_provider_usage_logs');
        Schema::dropIfExists('agency_face_quotas');
        Schema::dropIfExists('biometric_deletions');
        Schema::dropIfExists('face_search_matches');
        Schema::dropIfExists('face_search_sessions');
        Schema::dropIfExists('temporary_selfies');
        Schema::dropIfExists('biometric_consents');
        Schema::dropIfExists('face_provider_references');
        Schema::dropIfExists('face_asset_index_states');
        Schema::dropIfExists('face_collections');
    }

    private function applyPostgresChecks(): void
    {
        DB::statement("ALTER TABLE face_collections ADD CONSTRAINT face_collections_status_chk CHECK (status IN ('creating', 'active', 'deleting', 'deleted', 'failed') AND index_generation >= 1 AND indexed_photo_count >= 0)");
        DB::statement("ALTER TABLE face_collections ADD CONSTRAINT face_collections_deletion_chk CHECK (deletion_phase IN ('not_deleting', 'deletion_pending', 'deleting', 'completed', 'blocked'))");
        DB::statement("ALTER TABLE face_asset_index_states ADD CONSTRAINT face_asset_index_states_status_chk CHECK (status IN ('pending', 'processing', 'indexed', 'no_faces', 'failed', 'stale', 'deleted') AND asset_version >= 1 AND index_generation >= 1 AND faces_detected_count >= 0)");
        DB::statement("ALTER TABLE face_provider_references ADD CONSTRAINT face_provider_references_status_chk CHECK (status IN ('active', 'deleted') AND face_index >= 0)");
        DB::statement("ALTER TABLE biometric_consents ADD CONSTRAINT biometric_consents_status_chk CHECK (status IN ('granted', 'withdrawn', 'expired', 'erased') AND lifecycle_generation >= 1)");
        DB::statement("ALTER TABLE temporary_selfies ADD CONSTRAINT temporary_selfies_status_chk CHECK (status IN ('staged', 'consumed', 'purged', 'expired') AND byte_size > 0 AND width > 0 AND height > 0)");
        DB::statement("ALTER TABLE face_search_sessions ADD CONSTRAINT face_search_sessions_status_chk CHECK (status IN ('queued', 'running', 'succeeded', 'no_face', 'no_match', 'low_confidence', 'failed', 'cancelled', 'expired') AND index_generation >= 1 AND lifecycle_generation >= 1 AND match_count >= 0)");
        DB::statement('ALTER TABLE face_search_matches ADD CONSTRAINT face_search_matches_bounds_chk CHECK (matched_asset_version >= 1 AND similarity_score >= 0 AND similarity_score <= 100 AND rank_order >= 1)');
        DB::statement("ALTER TABLE biometric_deletions ADD CONSTRAINT biometric_deletions_phase_chk CHECK (scope IN ('subject_erasure', 'collection_erasure', 'asset_erasure', 'consent_withdrawal') AND deletion_mode IN ('soft', 'immediate', 'compliance') AND phase IN ('not_deleting', 'deletion_pending', 'deleting', 'completed', 'blocked') AND fenced_lifecycle_generation >= 1 AND attempts >= 0)");
        DB::statement('ALTER TABLE agency_face_quotas ADD CONSTRAINT agency_face_quotas_nonneg_chk CHECK (monthly_index_used >= 0 AND monthly_search_used >= 0 AND monthly_credit_used >= 0)');
        DB::statement("ALTER TABLE face_provider_usage_logs ADD CONSTRAINT face_provider_usage_logs_nonneg_chk CHECK (credits_used >= 0 AND estimated_micro_usd >= 0 AND attempts >= 1 AND operation_type IN ('index_photo', 'search_selfie', 'create_collection', 'delete_collection', 'delete_photo'))");
        DB::statement("ALTER TABLE face_webhook_events ADD CONSTRAINT face_webhook_events_status_chk CHECK (status IN ('received', 'processed', 'ignored', 'failed') AND attempts >= 1)");
    }
};
