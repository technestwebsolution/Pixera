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
        Schema::table('storage_linked_folders', function (Blueprint $table): void {
            $table->string('sync_phase', 32)->default('idle')->after('sync_status');
            $table->text('inventory_next_page_token')->nullable()->after('sync_phase');
            $table->timestamp('inventory_completed_at')->nullable()->after('inventory_next_page_token');
            $table->timestamp('sync_started_at')->nullable()->after('inventory_completed_at');
            $table->unsignedInteger('discovered_count')->default(0)->after('sync_started_at');
            $table->unsignedInteger('registered_count')->default(0)->after('discovered_count');
            $table->unsignedInteger('updated_count')->default(0)->after('registered_count');
            $table->unsignedInteger('unavailable_count')->default(0)->after('updated_count');
            $table->unsignedInteger('failed_count')->default(0)->after('unavailable_count');
            $table->string('last_error_message', 255)->nullable()->after('last_error_code');
        });

        Schema::table('storage_sync_cursors', function (Blueprint $table): void {
            $table->unsignedInteger('connection_generation')->default(1)->after('cursor_scope');
            $table->text('pending_next_page_token')->nullable()->after('cursor_value');
            $table->timestamp('last_reconciled_at')->nullable()->after('cursor_updated_at');
        });

        Schema::table('storage_notification_channels', function (Blueprint $table): void {
            $table->unsignedInteger('connection_generation')->default(1)->after('channel_secret_hash');
            $table->string('registration_status', 32)->default('pending')->after('status');
            $table->string('renewal_status', 32)->default('idle')->after('registration_status');
            $table->timestamp('last_notification_at')->nullable()->after('renewal_status');
            $table->unsignedBigInteger('last_message_number')->nullable()->after('last_notification_at');
            $table->string('last_resource_state', 32)->nullable()->after('last_message_number');
            $table->uuid('renewed_from_channel_id')->nullable()->after('last_resource_state');
            $table->timestamp('stopped_at')->nullable()->after('renewed_from_channel_id');
            $table->string('last_error_code', 64)->nullable()->after('stopped_at');
        });

        Schema::table('storage_sync_work_intents', function (Blueprint $table): void {
            $table->uuid('target_id')->nullable()->after('linked_folder_id');
            $table->unsignedInteger('asset_version')->nullable()->after('target_id');
            $table->string('variant', 32)->nullable()->after('asset_version');
            $table->unsignedInteger('connection_generation')->nullable()->after('variant');
            $table->unsignedInteger('gallery_lifecycle_generation')->nullable()->after('connection_generation');
            $table->json('payload')->nullable()->after('gallery_lifecycle_generation');
            $table->timestamp('lease_expires_at')->nullable()->after('claimed_at');

            $table->index(['agency_id', 'status', 'intent_type'], 'storage_sync_work_intents_agency_status_idx');
            $table->index(['status', 'lease_expires_at'], 'storage_sync_work_intents_lease_idx');
        });

        Schema::table('storage_objects', function (Blueprint $table): void {
            $table->string('external_parent_folder_id', 191)->nullable()->after('external_file_id');
        });

        Schema::table('gallery_assets', function (Blueprint $table): void {
            $table->boolean('biometric_excluded')->default(false)->after('publication_status');
            $table->timestamp('biometric_excluded_at')->nullable()->after('biometric_excluded');
        });

        Schema::table('asset_variants', function (Blueprint $table): void {
            $table->string('status', 32)->default('ready')->after('byte_size');
            $table->unsignedBigInteger('access_count')->default(0)->after('status');
            $table->string('source_checksum', 128)->nullable()->after('access_count');
            $table->timestamp('generated_at')->nullable()->after('last_accessed_at');

            $table->index(['agency_id', 'status', 'last_accessed_at'], 'asset_variants_agency_lru_idx');
            $table->index(['status', 'last_accessed_at'], 'asset_variants_global_lru_idx');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE storage_sync_work_intents DROP CONSTRAINT IF EXISTS storage_sync_work_intents_type_chk');
            DB::statement("ALTER TABLE storage_sync_work_intents ADD CONSTRAINT storage_sync_work_intents_type_chk CHECK (intent_type IN ('folder_delta_sync', 'full_resync', 'channel_renewal', 'webhook_dirty_signal', 'drive_sync_changes', 'drive_initial_inventory', 'drive_full_recovery', 'generate_thumbnail', 'face_index_prepare', 'face_index_remove'))");
            DB::statement('ALTER TABLE storage_notification_channels DROP CONSTRAINT IF EXISTS storage_notification_channels_status_chk');
            DB::statement("ALTER TABLE storage_notification_channels ADD CONSTRAINT storage_notification_channels_status_chk CHECK (status IN ('active', 'expiring', 'expired', 'stopped', 'failed'))");
            DB::statement('ALTER TABLE storage_objects DROP CONSTRAINT IF EXISTS storage_objects_status_chk');
            DB::statement("ALTER TABLE storage_objects ADD CONSTRAINT storage_objects_status_chk CHECK (status IN ('active', 'inactive', 'deleted'))");
            DB::statement('ALTER TABLE gallery_assets DROP CONSTRAINT IF EXISTS gallery_assets_status_chk');
            DB::statement("ALTER TABLE gallery_assets ADD CONSTRAINT gallery_assets_status_chk CHECK (publication_status IN ('draft', 'published', 'hidden', 'unavailable', 'deleted'))");
            DB::statement('ALTER TABLE media_upload_intents DROP CONSTRAINT IF EXISTS media_upload_intents_status_chk');
            DB::statement("ALTER TABLE media_upload_intents ADD CONSTRAINT media_upload_intents_status_chk CHECK (status IN ('pending', 'uploaded', 'registered', 'failed', 'expired', 'abandoned'))");

            DB::statement("ALTER TABLE storage_linked_folders ADD CONSTRAINT storage_linked_folders_phase_chk CHECK (sync_phase IN ('idle', 'inventory_pending', 'inventory_running', 'syncing', 'completed', 'reauth_required', 'failed') AND discovered_count >= 0 AND registered_count >= 0 AND updated_count >= 0 AND unavailable_count >= 0 AND failed_count >= 0)");
            DB::statement('ALTER TABLE storage_sync_cursors ADD CONSTRAINT storage_sync_cursors_gen_chk CHECK (connection_generation >= 1)');
            DB::statement("ALTER TABLE storage_notification_channels ADD CONSTRAINT storage_notification_channels_lifecycle_chk CHECK (connection_generation >= 1 AND registration_status IN ('pending', 'active', 'renewing', 'stopped', 'expired', 'failed') AND renewal_status IN ('idle', 'scheduled', 'renewing', 'renewed', 'failed'))");
            DB::statement("ALTER TABLE asset_variants ADD CONSTRAINT asset_variants_status_chk CHECK (status IN ('generating', 'ready', 'invalidated', 'evicted', 'failed') AND access_count >= 0 AND byte_size >= 0)");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE asset_variants DROP CONSTRAINT IF EXISTS asset_variants_status_chk');
            DB::statement('ALTER TABLE storage_notification_channels DROP CONSTRAINT IF EXISTS storage_notification_channels_lifecycle_chk');
            DB::statement('ALTER TABLE storage_sync_cursors DROP CONSTRAINT IF EXISTS storage_sync_cursors_gen_chk');
            DB::statement('ALTER TABLE storage_linked_folders DROP CONSTRAINT IF EXISTS storage_linked_folders_phase_chk');

            DB::statement('ALTER TABLE media_upload_intents DROP CONSTRAINT IF EXISTS media_upload_intents_status_chk');
            DB::statement("ALTER TABLE media_upload_intents ADD CONSTRAINT media_upload_intents_status_chk CHECK (status IN ('pending', 'uploaded', 'registered', 'failed', 'expired'))");
            DB::statement('ALTER TABLE gallery_assets DROP CONSTRAINT IF EXISTS gallery_assets_status_chk');
            DB::statement("ALTER TABLE gallery_assets ADD CONSTRAINT gallery_assets_status_chk CHECK (publication_status IN ('draft', 'published', 'hidden', 'deleted'))");
            DB::statement('ALTER TABLE storage_objects DROP CONSTRAINT IF EXISTS storage_objects_status_chk');
            DB::statement("ALTER TABLE storage_objects ADD CONSTRAINT storage_objects_status_chk CHECK (status IN ('active', 'deleted'))");
            DB::statement('ALTER TABLE storage_notification_channels DROP CONSTRAINT IF EXISTS storage_notification_channels_status_chk');
            DB::statement("ALTER TABLE storage_notification_channels ADD CONSTRAINT storage_notification_channels_status_chk CHECK (status IN ('active', 'expiring', 'expired', 'stopped'))");
            DB::statement('ALTER TABLE storage_sync_work_intents DROP CONSTRAINT IF EXISTS storage_sync_work_intents_type_chk');
            DB::statement("ALTER TABLE storage_sync_work_intents ADD CONSTRAINT storage_sync_work_intents_type_chk CHECK (intent_type IN ('folder_delta_sync', 'full_resync', 'channel_renewal', 'webhook_dirty_signal'))");
        }

        Schema::table('asset_variants', function (Blueprint $table): void {
            $table->dropIndex('asset_variants_global_lru_idx');
            $table->dropIndex('asset_variants_agency_lru_idx');
            $table->dropColumn(['status', 'access_count', 'source_checksum', 'generated_at']);
        });

        Schema::table('gallery_assets', function (Blueprint $table): void {
            $table->dropColumn(['biometric_excluded', 'biometric_excluded_at']);
        });

        Schema::table('storage_objects', function (Blueprint $table): void {
            $table->dropColumn(['external_parent_folder_id']);
        });

        Schema::table('storage_sync_work_intents', function (Blueprint $table): void {
            $table->dropIndex('storage_sync_work_intents_lease_idx');
            $table->dropIndex('storage_sync_work_intents_agency_status_idx');
            $table->dropColumn([
                'target_id',
                'asset_version',
                'variant',
                'connection_generation',
                'gallery_lifecycle_generation',
                'payload',
                'lease_expires_at',
            ]);
        });

        Schema::table('storage_notification_channels', function (Blueprint $table): void {
            $table->dropColumn([
                'connection_generation',
                'registration_status',
                'renewal_status',
                'last_notification_at',
                'last_message_number',
                'last_resource_state',
                'renewed_from_channel_id',
                'stopped_at',
                'last_error_code',
            ]);
        });

        Schema::table('storage_sync_cursors', function (Blueprint $table): void {
            $table->dropColumn(['connection_generation', 'pending_next_page_token', 'last_reconciled_at']);
        });

        Schema::table('storage_linked_folders', function (Blueprint $table): void {
            $table->dropColumn([
                'sync_phase',
                'inventory_next_page_token',
                'inventory_completed_at',
                'sync_started_at',
                'discovered_count',
                'registered_count',
                'updated_count',
                'unavailable_count',
                'failed_count',
                'last_error_message',
            ]);
        });
    }
};
