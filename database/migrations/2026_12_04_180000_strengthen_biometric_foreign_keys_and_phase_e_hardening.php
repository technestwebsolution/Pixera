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
        // 1. Pre-flight integrity audit: abort loudly rather than discarding inconsistent historical rows.
        $invalidSelfieCount = (int) DB::table('temporary_selfies')
            ->leftJoin('biometric_consents', 'temporary_selfies.consent_id', '=', 'biometric_consents.id')
            ->where(function ($q): void {
                $q->whereNull('biometric_consents.id')
                    ->orWhereColumn('temporary_selfies.agency_id', '!=', 'biometric_consents.agency_id')
                    ->orWhereColumn('temporary_selfies.gallery_id', '!=', 'biometric_consents.gallery_id')
                    ->orWhereColumn('temporary_selfies.subject_id', '!=', 'biometric_consents.subject_id');
            })
            ->count();

        if ($invalidSelfieCount > 0) {
            throw new RuntimeException(sprintf('Biometric integrity preflight failed: %d mismatched temporary_selfies record(s) require controlled remediation.', $invalidSelfieCount));
        }

        $invalidSessionConsentCount = (int) DB::table('face_search_sessions')
            ->leftJoin('biometric_consents', 'face_search_sessions.consent_id', '=', 'biometric_consents.id')
            ->where(function ($q): void {
                $q->whereNull('biometric_consents.id')
                    ->orWhereColumn('face_search_sessions.agency_id', '!=', 'biometric_consents.agency_id')
                    ->orWhereColumn('face_search_sessions.gallery_id', '!=', 'biometric_consents.gallery_id')
                    ->orWhereColumn('face_search_sessions.subject_id', '!=', 'biometric_consents.subject_id')
                    ->orWhereColumn('face_search_sessions.grant_id', '!=', 'biometric_consents.grant_id');
            })
            ->count();

        if ($invalidSessionConsentCount > 0) {
            throw new RuntimeException(sprintf('Biometric integrity preflight failed: %d mismatched face_search_sessions consent record(s) require controlled remediation.', $invalidSessionConsentCount));
        }

        $invalidDeletionCollectionCount = (int) DB::table('biometric_deletions')
            ->whereNotNull('collection_id')
            ->leftJoin('face_collections', 'biometric_deletions.collection_id', '=', 'face_collections.id')
            ->where(function ($q): void {
                $q->whereNull('face_collections.id')
                    ->orWhereColumn('biometric_deletions.agency_id', '!=', 'face_collections.agency_id')
                    ->orWhereColumn('biometric_deletions.gallery_id', '!=', 'face_collections.gallery_id');
            })
            ->count();

        if ($invalidDeletionCollectionCount > 0) {
            throw new RuntimeException(sprintf('Biometric integrity preflight failed: %d cross-gallery biometric_deletions collection reference(s) require controlled remediation.', $invalidDeletionCollectionCount));
        }

        // 2. Add full-tuple unique keys on parent biometric tables.
        Schema::table('biometric_consents', function (Blueprint $table): void {
            $table->unique(
                ['agency_id', 'gallery_id', 'subject_id', 'grant_id', 'id'],
                'biometric_consents_scoped_grant_id_unique',
            );
        });

        Schema::table('face_collections', function (Blueprint $table): void {
            $table->unique(
                ['agency_id', 'gallery_id', 'id'],
                'face_collections_agency_gallery_id_unique',
            );
        });

        // 3. Add grant_id to temporary_selfies, backfill from verified matching consent, then enforce NOT NULL + composite FKs.
        Schema::table('temporary_selfies', function (Blueprint $table): void {
            $table->uuid('grant_id')->nullable()->after('subject_id');
        });

        $selfieRows = DB::table('temporary_selfies')->select(['id', 'consent_id'])->get();
        foreach ($selfieRows as $row) {
            $grantId = DB::table('biometric_consents')->where('id', $row->consent_id)->value('grant_id');
            if (! is_string($grantId) || $grantId === '') {
                throw new RuntimeException('Unable to backfill grant_id for temporary_selfies record '.$row->id);
            }
            DB::table('temporary_selfies')->where('id', $row->id)->update(['grant_id' => $grantId]);
        }

        $invalidSessionSelfieCount = (int) DB::table('face_search_sessions')
            ->whereNotNull('temporary_selfie_id')
            ->leftJoin('temporary_selfies', 'face_search_sessions.temporary_selfie_id', '=', 'temporary_selfies.id')
            ->where(function ($q): void {
                $q->whereNull('temporary_selfies.id')
                    ->orWhereColumn('face_search_sessions.agency_id', '!=', 'temporary_selfies.agency_id')
                    ->orWhereColumn('face_search_sessions.gallery_id', '!=', 'temporary_selfies.gallery_id')
                    ->orWhereColumn('face_search_sessions.subject_id', '!=', 'temporary_selfies.subject_id')
                    ->orWhereColumn('face_search_sessions.grant_id', '!=', 'temporary_selfies.grant_id')
                    ->orWhereColumn('face_search_sessions.consent_id', '!=', 'temporary_selfies.consent_id');
            })
            ->count();

        if ($invalidSessionSelfieCount > 0) {
            throw new RuntimeException(sprintf('Biometric integrity preflight failed: %d cross-consent temporary_selfie reference(s) in face_search_sessions.', $invalidSessionSelfieCount));
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE temporary_selfies ALTER COLUMN grant_id SET NOT NULL');
        }

        Schema::table('temporary_selfies', function (Blueprint $table): void {
            $table->unique(
                ['agency_id', 'gallery_id', 'subject_id', 'grant_id', 'consent_id', 'id'],
                'temporary_selfies_full_scope_id_unique',
            );
        });

        if (DB::getDriverName() === 'pgsql') {
            Schema::table('temporary_selfies', function (Blueprint $table): void {
                $table->dropForeign('temporary_selfies_consent_fk');
                $table->foreign(
                    ['agency_id', 'gallery_id', 'subject_id', 'grant_id', 'consent_id'],
                    'temporary_selfies_consent_scoped_fk',
                )
                    ->references(['agency_id', 'gallery_id', 'subject_id', 'grant_id', 'id'])
                    ->on('biometric_consents')
                    ->restrictOnDelete();
            });

            Schema::table('face_search_sessions', function (Blueprint $table): void {
                $table->dropForeign('face_search_sessions_consent_fk');
                $table->dropForeign('face_search_sessions_selfie_fk');

                $table->foreign(
                    ['agency_id', 'gallery_id', 'subject_id', 'grant_id', 'consent_id'],
                    'face_search_sessions_consent_scoped_fk',
                )
                    ->references(['agency_id', 'gallery_id', 'subject_id', 'grant_id', 'id'])
                    ->on('biometric_consents')
                    ->restrictOnDelete();

                // Standard SQL/PostgreSQL MATCH SIMPLE: allows NULL temporary_selfie_id; when non-null enforces all 6 tuple fields match.
                $table->foreign(
                    ['agency_id', 'gallery_id', 'subject_id', 'grant_id', 'consent_id', 'temporary_selfie_id'],
                    'face_search_sessions_selfie_scoped_fk',
                )
                    ->references(['agency_id', 'gallery_id', 'subject_id', 'grant_id', 'consent_id', 'id'])
                    ->on('temporary_selfies')
                    ->restrictOnDelete();
            });

            Schema::table('biometric_deletions', function (Blueprint $table): void {
                $table->dropForeign('biometric_deletions_collection_fk');
                $table->foreign(
                    ['agency_id', 'gallery_id', 'collection_id'],
                    'biometric_deletions_collection_gallery_fk',
                )
                    ->references(['agency_id', 'gallery_id', 'id'])
                    ->on('face_collections')
                    ->restrictOnDelete();
            });
        }

        // 4. Hardening columns for Phase D/E findings (#2, #3, #4, #5, #7)
        Schema::table('gallery_assets', function (Blueprint $table): void {
            $table->string('last_intentional_publication_status', 32)->nullable()->after('publication_status');
            $table->timestamp('last_synced_at')->nullable()->after('published_at');
        });

        Schema::table('storage_linked_folders', function (Blueprint $table): void {
            $table->timestamp('recovery_started_at')->nullable()->after('sync_started_at');
        });

        Schema::table('storage_sync_work_intents', function (Blueprint $table): void {
            $table->string('claim_token', 64)->nullable()->after('claimed_by');
            $table->unsignedInteger('claim_generation')->default(0)->after('claim_token');
            $table->timestamp('recheck_requested_at')->nullable()->after('lease_expires_at');

            $table->index(['agency_id', 'id', 'claim_generation'], 'storage_sync_work_intents_claim_fence_idx');
        });

        Schema::table('storage_oauth_states', function (Blueprint $table): void {
            $table->string('session_id_hash', 64)->nullable()->after('user_id');
        });

        Schema::table('media_upload_intents', function (Blueprint $table): void {
            $table->unsignedInteger('connection_generation')->nullable()->after('storage_connection_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE storage_sync_work_intents ADD CONSTRAINT storage_sync_work_intents_claim_gen_chk CHECK (claim_generation >= 0)');
            DB::statement("ALTER TABLE gallery_assets ADD CONSTRAINT gallery_assets_intentional_pub_chk CHECK (last_intentional_publication_status IS NULL OR last_intentional_publication_status IN ('draft', 'published', 'hidden'))");
            DB::statement('ALTER TABLE media_upload_intents DROP CONSTRAINT IF EXISTS media_upload_intents_status_chk');
            DB::statement("ALTER TABLE media_upload_intents ADD CONSTRAINT media_upload_intents_status_chk CHECK (status IN ('pending', 'uploading', 'uploaded', 'registered', 'failed', 'expired', 'abandoned'))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE media_upload_intents DROP CONSTRAINT IF EXISTS media_upload_intents_status_chk');
            DB::statement("ALTER TABLE media_upload_intents ADD CONSTRAINT media_upload_intents_status_chk CHECK (status IN ('pending', 'uploaded', 'registered', 'failed', 'expired', 'abandoned'))");
            DB::statement('ALTER TABLE gallery_assets DROP CONSTRAINT IF EXISTS gallery_assets_intentional_pub_chk');
            DB::statement('ALTER TABLE storage_sync_work_intents DROP CONSTRAINT IF EXISTS storage_sync_work_intents_claim_gen_chk');
        }

        Schema::table('media_upload_intents', function (Blueprint $table): void {
            $table->dropColumn(['connection_generation']);
        });

        Schema::table('storage_oauth_states', function (Blueprint $table): void {
            $table->dropColumn(['session_id_hash']);
        });

        Schema::table('storage_sync_work_intents', function (Blueprint $table): void {
            $table->dropIndex('storage_sync_work_intents_claim_fence_idx');
            $table->dropColumn(['claim_token', 'claim_generation', 'recheck_requested_at']);
        });

        Schema::table('storage_linked_folders', function (Blueprint $table): void {
            $table->dropColumn(['recovery_started_at']);
        });

        Schema::table('gallery_assets', function (Blueprint $table): void {
            $table->dropColumn(['last_intentional_publication_status', 'last_synced_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            Schema::table('biometric_deletions', function (Blueprint $table): void {
                $table->dropForeign('biometric_deletions_collection_gallery_fk');
                $table->foreign(['agency_id', 'collection_id'], 'biometric_deletions_collection_fk')
                    ->references(['agency_id', 'id'])
                    ->on('face_collections')
                    ->restrictOnDelete();
            });

            Schema::table('face_search_sessions', function (Blueprint $table): void {
                $table->dropForeign('face_search_sessions_selfie_scoped_fk');
                $table->dropForeign('face_search_sessions_consent_scoped_fk');

                $table->foreign(['agency_id', 'consent_id'], 'face_search_sessions_consent_fk')
                    ->references(['agency_id', 'id'])
                    ->on('biometric_consents')
                    ->restrictOnDelete();

                $table->foreign(['agency_id', 'gallery_id', 'subject_id', 'temporary_selfie_id'], 'face_search_sessions_selfie_fk')
                    ->references(['agency_id', 'gallery_id', 'subject_id', 'id'])
                    ->on('temporary_selfies')
                    ->restrictOnDelete();
            });

            Schema::table('temporary_selfies', function (Blueprint $table): void {
                $table->dropForeign('temporary_selfies_consent_scoped_fk');
                $table->foreign(['agency_id', 'consent_id'], 'temporary_selfies_consent_fk')
                    ->references(['agency_id', 'id'])
                    ->on('biometric_consents')
                    ->restrictOnDelete();
            });
        }

        Schema::table('temporary_selfies', function (Blueprint $table): void {
            $table->dropUnique('temporary_selfies_full_scope_id_unique');
            $table->dropColumn(['grant_id']);
        });

        Schema::table('face_collections', function (Blueprint $table): void {
            $table->dropUnique('face_collections_agency_gallery_id_unique');
        });

        Schema::table('biometric_consents', function (Blueprint $table): void {
            $table->dropUnique('biometric_consents_scoped_grant_id_unique');
        });
    }
};
