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
        Schema::create('agency_storage_connections', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('agency_id');
            $table->string('provider', 64);
            $table->string('external_account_id', 191);
            $table->string('external_account_email', 191)->nullable();
            $table->text('encrypted_access_credential')->nullable();
            $table->text('encrypted_refresh_credential')->nullable();
            $table->timestamp('credential_expires_at')->nullable();
            $table->json('granted_scopes')->nullable();
            $table->string('status', 32)->default('active');
            $table->unsignedBigInteger('connected_by_user_id')->nullable();
            $table->timestamp('last_verified_at')->nullable();
            $table->timestamps();

            $table->unique(['agency_id', 'id'], 'agency_storage_connections_agency_id_unique');
            $table->index(['agency_id', 'status'], 'agency_storage_connections_agency_status_idx');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->foreign('connected_by_user_id')->references('id')->on('users')->nullOnDelete();
        });

        DB::statement(
            "CREATE UNIQUE INDEX agency_storage_connections_one_active_per_agency ON agency_storage_connections (agency_id) WHERE status = 'active'"
        );

        Schema::create('storage_linked_folders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('agency_id');
            $table->uuid('storage_connection_id');
            $table->string('external_folder_id', 191);
            $table->string('folder_name', 255);
            $table->string('sync_status', 32)->default('active');
            $table->timestamp('last_synced_at')->nullable();
            $table->string('last_error_code', 64)->nullable();
            $table->timestamps();

            $table->unique(['agency_id', 'id'], 'storage_linked_folders_agency_id_unique');
            $table->unique(['agency_id', 'storage_connection_id', 'id'], 'storage_linked_folders_agency_conn_id_unique');
            $table->unique(['agency_id', 'storage_connection_id', 'external_folder_id'], 'storage_linked_folders_external_unique');
            $table->foreign(['agency_id', 'storage_connection_id'], 'storage_linked_folders_connection_fk')
                ->references(['agency_id', 'id'])
                ->on('agency_storage_connections')
                ->restrictOnDelete();
        });

        Schema::create('storage_sync_cursors', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('agency_id');
            $table->uuid('storage_connection_id');
            $table->uuid('linked_folder_id')->nullable();
            $table->string('cursor_scope', 32)->default('drive_changes');
            $table->text('cursor_value')->nullable();
            $table->timestamp('cursor_updated_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['agency_id', 'storage_connection_id', 'cursor_scope', 'linked_folder_id'],
                'storage_sync_cursors_folder_scope_unique'
            );
            $table->foreign(['agency_id', 'storage_connection_id'], 'storage_sync_cursors_connection_fk')
                ->references(['agency_id', 'id'])
                ->on('agency_storage_connections')
                ->restrictOnDelete();
            $table->foreign(['agency_id', 'storage_connection_id', 'linked_folder_id'], 'storage_sync_cursors_folder_fk')
                ->references(['agency_id', 'storage_connection_id', 'id'])
                ->on('storage_linked_folders')
                ->restrictOnDelete();
        });

        DB::statement(
            'CREATE UNIQUE INDEX storage_sync_cursors_connection_scope_unique ON storage_sync_cursors (agency_id, storage_connection_id, cursor_scope) WHERE linked_folder_id IS NULL'
        );

        Schema::create('storage_notification_channels', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('agency_id');
            $table->uuid('storage_connection_id');
            $table->uuid('linked_folder_id')->nullable();
            $table->string('external_channel_id', 191);
            $table->string('external_resource_id', 191)->nullable();
            $table->string('channel_secret_hash', 64);
            $table->timestamp('expires_at');
            $table->string('status', 32)->default('active');
            $table->timestamps();

            $table->unique(['external_channel_id'], 'storage_notification_channels_external_unique');
            $table->unique(['agency_id', 'external_channel_id'], 'storage_notification_channels_agency_ext_unique');
            $table->index(['status', 'expires_at'], 'storage_notification_channels_expiry_idx');
            $table->foreign(['agency_id', 'storage_connection_id'], 'storage_notification_channels_connection_fk')
                ->references(['agency_id', 'id'])
                ->on('agency_storage_connections')
                ->restrictOnDelete();
            $table->foreign(['agency_id', 'storage_connection_id', 'linked_folder_id'], 'storage_notification_channels_folder_fk')
                ->references(['agency_id', 'storage_connection_id', 'id'])
                ->on('storage_linked_folders')
                ->restrictOnDelete();
        });

        Schema::create('storage_sync_work_intents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('agency_id');
            $table->uuid('storage_connection_id');
            $table->uuid('linked_folder_id')->nullable();
            $table->string('intent_type', 48);
            $table->string('dedupe_key', 128);
            $table->string('status', 32)->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('available_at')->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->string('claimed_by', 128)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('last_error_code', 64)->nullable();
            $table->timestamps();

            $table->index(['status', 'available_at'], 'storage_sync_work_intents_queue_idx');
            $table->foreign(['agency_id', 'storage_connection_id'], 'storage_sync_work_intents_connection_fk')
                ->references(['agency_id', 'id'])
                ->on('agency_storage_connections')
                ->restrictOnDelete();
            $table->foreign(['agency_id', 'storage_connection_id', 'linked_folder_id'], 'storage_sync_work_intents_folder_fk')
                ->references(['agency_id', 'storage_connection_id', 'id'])
                ->on('storage_linked_folders')
                ->restrictOnDelete();
        });

        DB::statement(
            "CREATE UNIQUE INDEX storage_sync_work_intents_active_dedupe_unique ON storage_sync_work_intents (agency_id, storage_connection_id, dedupe_key) WHERE status IN ('pending', 'claimed')"
        );

        Schema::create('galleries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('agency_id');
            // M03 Events does not exist yet; nullable UUID without a foreign key preserves boundary isolation.
            $table->uuid('event_id')->nullable();
            $table->uuid('storage_connection_id')->nullable();
            $table->uuid('linked_folder_id')->nullable();
            $table->string('title', 200);
            $table->string('slug', 160);
            $table->string('status', 32)->default('draft');
            $table->string('access_policy', 32)->default('link_only');
            $table->boolean('full_gallery_enabled')->default(true);
            $table->boolean('face_recognition_enabled')->default(false);
            $table->boolean('download_allowed_default')->default(true);
            $table->boolean('watermark_required_default')->default(false);
            $table->unsignedInteger('lifecycle_generation')->default(1);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(['agency_id', 'id'], 'galleries_agency_id_unique');
            $table->unique(['agency_id', 'slug'], 'galleries_agency_slug_unique');
            $table->index(['agency_id', 'status'], 'galleries_agency_status_idx');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->foreign(['agency_id', 'storage_connection_id'], 'galleries_storage_connection_fk')
                ->references(['agency_id', 'id'])
                ->on('agency_storage_connections')
                ->restrictOnDelete();
            $table->foreign(['agency_id', 'storage_connection_id', 'linked_folder_id'], 'galleries_linked_folder_fk')
                ->references(['agency_id', 'storage_connection_id', 'id'])
                ->on('storage_linked_folders')
                ->restrictOnDelete();
        });

        Schema::create('storage_objects', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('agency_id');
            $table->uuid('storage_connection_id')->nullable();
            $table->string('source_kind', 32);
            $table->string('external_file_id', 191)->nullable();
            $table->unsignedInteger('current_version')->default(1);
            $table->string('original_filename', 255);
            $table->string('mime_type', 127);
            $table->unsignedBigInteger('byte_size');
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->string('content_checksum', 128);
            $table->string('private_storage_path', 512)->nullable();
            $table->string('status', 32)->default('active');
            $table->timestamps();

            $table->unique(['agency_id', 'id'], 'storage_objects_agency_id_unique');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->foreign(['agency_id', 'storage_connection_id'], 'storage_objects_connection_fk')
                ->references(['agency_id', 'id'])
                ->on('agency_storage_connections')
                ->restrictOnDelete();
        });

        DB::statement(
            'CREATE UNIQUE INDEX storage_objects_external_file_unique ON storage_objects (agency_id, storage_connection_id, external_file_id) WHERE external_file_id IS NOT NULL'
        );

        Schema::create('storage_object_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('agency_id');
            $table->uuid('storage_object_id');
            $table->unsignedInteger('version_number');
            $table->string('content_checksum', 128);
            $table->string('mime_type', 127);
            $table->unsignedBigInteger('byte_size');
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->string('external_revision_id', 191)->nullable();
            $table->string('private_storage_path', 512)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['agency_id', 'storage_object_id', 'version_number'], 'storage_object_versions_composite_unique');
            $table->foreign(['agency_id', 'storage_object_id'], 'storage_object_versions_object_fk')
                ->references(['agency_id', 'id'])
                ->on('storage_objects')
                ->restrictOnDelete();
        });

        Schema::create('gallery_assets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('agency_id');
            $table->uuid('gallery_id');
            $table->uuid('storage_object_id');
            $table->unsignedInteger('current_version')->default(1);
            $table->string('source_kind', 32);
            $table->string('publication_status', 32)->default('draft');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamp('captured_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(['agency_id', 'gallery_id', 'id'], 'gallery_assets_agency_gallery_id_unique');
            $table->unique(['agency_id', 'gallery_id', 'storage_object_id'], 'gallery_assets_gallery_object_unique');
            $table->index(['agency_id', 'gallery_id', 'publication_status', 'sort_order'], 'gallery_assets_browse_idx');
            $table->foreign(['agency_id', 'gallery_id'], 'gallery_assets_gallery_fk')
                ->references(['agency_id', 'id'])
                ->on('galleries')
                ->restrictOnDelete();
            $table->foreign(['agency_id', 'storage_object_id', 'current_version'], 'gallery_assets_object_version_fk')
                ->references(['agency_id', 'storage_object_id', 'version_number'])
                ->on('storage_object_versions')
                ->restrictOnDelete();
        });

        Schema::create('media_upload_intents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('agency_id');
            $table->uuid('gallery_id');
            $table->string('idempotency_key', 128);
            $table->string('original_filename', 255);
            $table->string('mime_type', 127);
            $table->unsignedBigInteger('expected_byte_size');
            $table->string('expected_checksum', 128);
            $table->string('status', 32)->default('pending');
            $table->uuid('storage_object_id')->nullable();
            $table->uuid('gallery_asset_id')->nullable();
            $table->unsignedBigInteger('initiated_by_user_id')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->unique(['agency_id', 'gallery_id', 'idempotency_key'], 'media_upload_intents_idempotency_unique');
            $table->foreign(['agency_id', 'gallery_id'], 'media_upload_intents_gallery_fk')
                ->references(['agency_id', 'id'])
                ->on('galleries')
                ->restrictOnDelete();
            $table->foreign(['agency_id', 'storage_object_id'], 'media_upload_intents_object_fk')
                ->references(['agency_id', 'id'])
                ->on('storage_objects')
                ->restrictOnDelete();
            $table->foreign(['agency_id', 'gallery_id', 'gallery_asset_id'], 'media_upload_intents_asset_fk')
                ->references(['agency_id', 'gallery_id', 'id'])
                ->on('gallery_assets')
                ->restrictOnDelete();
            $table->foreign('initiated_by_user_id')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('asset_variants', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('agency_id');
            $table->uuid('storage_object_id');
            $table->unsignedInteger('asset_version');
            $table->string('variant', 32);
            $table->string('disk', 32)->default('local');
            $table->string('storage_path', 512);
            $table->string('mime_type', 127);
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->unsignedBigInteger('byte_size');
            $table->timestamp('last_accessed_at')->nullable();
            $table->timestamps();

            $table->unique(['agency_id', 'storage_object_id', 'asset_version', 'variant'], 'asset_variants_object_version_variant_unique');
            $table->foreign(['agency_id', 'storage_object_id', 'asset_version'], 'asset_variants_object_version_fk')
                ->references(['agency_id', 'storage_object_id', 'version_number'])
                ->on('storage_object_versions')
                ->restrictOnDelete();
        });

        Schema::create('gallery_subjects', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('agency_id');
            $table->uuid('gallery_id');
            $table->string('subject_type', 32);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('display_label', 120)->nullable();
            $table->unsignedInteger('lifecycle_generation')->default(1);
            $table->string('status', 32)->default('active');
            $table->timestamps();

            $table->unique(['agency_id', 'gallery_id', 'id'], 'gallery_subjects_composite_unique');
            $table->foreign(['agency_id', 'gallery_id'], 'gallery_subjects_gallery_fk')
                ->references(['agency_id', 'id'])
                ->on('galleries')
                ->restrictOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('gallery_grants', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('agency_id');
            $table->uuid('gallery_id');
            $table->uuid('subject_id');
            $table->string('authorization_kind', 32)->default('guest');
            $table->string('allowed_mode', 32)->default('both');
            $table->string('token_hash', 64);
            $table->boolean('download_allowed')->default(true);
            $table->boolean('watermark_required')->default(false);
            $table->unsignedInteger('lifecycle_generation')->default(1);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->unique(['token_hash'], 'gallery_grants_token_hash_unique');
            $table->unique(['agency_id', 'gallery_id', 'subject_id', 'id'], 'gallery_grants_composite_unique');
            $table->foreign(['agency_id', 'gallery_id', 'subject_id'], 'gallery_grants_subject_fk')
                ->references(['agency_id', 'gallery_id', 'id'])
                ->on('gallery_subjects')
                ->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            $this->applyPostgresChecks();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('gallery_grants');
        Schema::dropIfExists('gallery_subjects');
        Schema::dropIfExists('asset_variants');
        Schema::dropIfExists('media_upload_intents');
        Schema::dropIfExists('gallery_assets');
        Schema::dropIfExists('storage_object_versions');
        Schema::dropIfExists('storage_objects');
        Schema::dropIfExists('galleries');
        Schema::dropIfExists('storage_sync_work_intents');
        Schema::dropIfExists('storage_notification_channels');
        Schema::dropIfExists('storage_sync_cursors');
        Schema::dropIfExists('storage_linked_folders');
        Schema::dropIfExists('agency_storage_connections');
    }

    private function applyPostgresChecks(): void
    {
        DB::statement("ALTER TABLE agency_storage_connections ADD CONSTRAINT agency_storage_connections_status_chk CHECK (status IN ('pending', 'active', 'paused', 'revoked', 'disconnected'))");
        DB::statement("ALTER TABLE storage_linked_folders ADD CONSTRAINT storage_linked_folders_sync_status_chk CHECK (sync_status IN ('active', 'paused', 'detached', 'error'))");
        DB::statement("ALTER TABLE storage_sync_cursors ADD CONSTRAINT storage_sync_cursors_scope_chk CHECK (cursor_scope IN ('drive_changes', 'folder_listing'))");
        DB::statement("ALTER TABLE storage_notification_channels ADD CONSTRAINT storage_notification_channels_status_chk CHECK (status IN ('active', 'expiring', 'expired', 'stopped'))");
        DB::statement("ALTER TABLE storage_sync_work_intents ADD CONSTRAINT storage_sync_work_intents_type_chk CHECK (intent_type IN ('folder_delta_sync', 'full_resync', 'channel_renewal', 'webhook_dirty_signal'))");
        DB::statement("ALTER TABLE storage_sync_work_intents ADD CONSTRAINT storage_sync_work_intents_status_chk CHECK (status IN ('pending', 'claimed', 'completed', 'failed', 'cancelled'))");
        DB::statement('ALTER TABLE storage_sync_work_intents ADD CONSTRAINT storage_sync_work_intents_attempts_chk CHECK (attempts >= 0)');
        DB::statement("ALTER TABLE galleries ADD CONSTRAINT galleries_status_chk CHECK (status IN ('draft', 'published', 'archived', 'deleted'))");
        DB::statement("ALTER TABLE galleries ADD CONSTRAINT galleries_access_policy_chk CHECK (access_policy IN ('link_only', 'restricted', 'disabled'))");
        DB::statement('ALTER TABLE galleries ADD CONSTRAINT galleries_lifecycle_gen_chk CHECK (lifecycle_generation >= 1)');
        DB::statement("ALTER TABLE storage_objects ADD CONSTRAINT storage_objects_source_kind_chk CHECK (source_kind IN ('google_drive', 'direct_upload', 'fake'))");
        DB::statement('ALTER TABLE storage_objects ADD CONSTRAINT storage_objects_version_chk CHECK (current_version >= 1 AND byte_size > 0)');
        DB::statement("ALTER TABLE storage_objects ADD CONSTRAINT storage_objects_status_chk CHECK (status IN ('active', 'deleted'))");
        DB::statement('ALTER TABLE storage_object_versions ADD CONSTRAINT storage_object_versions_positive_chk CHECK (version_number >= 1 AND byte_size > 0)');
        DB::statement("ALTER TABLE gallery_assets ADD CONSTRAINT gallery_assets_status_chk CHECK (publication_status IN ('draft', 'published', 'hidden', 'deleted'))");
        DB::statement('ALTER TABLE gallery_assets ADD CONSTRAINT gallery_assets_version_chk CHECK (current_version >= 1)');
        DB::statement("ALTER TABLE media_upload_intents ADD CONSTRAINT media_upload_intents_status_chk CHECK (status IN ('pending', 'uploaded', 'registered', 'failed', 'expired'))");
        DB::statement('ALTER TABLE media_upload_intents ADD CONSTRAINT media_upload_intents_size_chk CHECK (expected_byte_size > 0)');
        DB::statement("ALTER TABLE asset_variants ADD CONSTRAINT asset_variants_variant_chk CHECK (variant IN ('thumb_sm', 'thumb_md', 'preview', 'watermarked_preview') AND asset_version >= 1 AND width > 0 AND height > 0 AND byte_size > 0)");
        DB::statement("ALTER TABLE gallery_subjects ADD CONSTRAINT gallery_subjects_type_user_chk CHECK ((subject_type = 'guest' AND user_id IS NULL) OR (subject_type = 'registered_account' AND user_id IS NOT NULL))");
        DB::statement("ALTER TABLE gallery_subjects ADD CONSTRAINT gallery_subjects_status_chk CHECK (status IN ('active', 'revoked', 'erased') AND lifecycle_generation >= 1)");
        DB::statement("ALTER TABLE gallery_grants ADD CONSTRAINT gallery_grants_modes_chk CHECK (authorization_kind IN ('guest', 'account') AND allowed_mode IN ('full', 'personalized', 'both') AND lifecycle_generation >= 1)");
    }
};
