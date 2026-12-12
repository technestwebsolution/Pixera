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
        Schema::table('agency_storage_connections', function (Blueprint $table): void {
            $table->unsignedInteger('lifecycle_generation')->default(1)->after('status');
            $table->timestamp('refresh_token_issued_at')->nullable()->after('credential_expires_at');
            $table->timestamp('revoked_at')->nullable()->after('last_verified_at');
            $table->string('last_error_code', 64)->nullable()->after('revoked_at');
        });

        Schema::create('storage_oauth_states', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('agency_id');
            $table->unsignedBigInteger('user_id');
            $table->string('provider', 64)->default('google_drive');
            $table->string('state_hash', 64);
            $table->text('encrypted_code_verifier');
            $table->string('redirect_uri', 512);
            $table->string('return_to', 255)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();

            $table->unique(['state_hash'], 'storage_oauth_states_hash_unique');
            $table->index(['agency_id', 'user_id', 'expires_at'], 'storage_oauth_states_lookup_idx');
            $table->foreign('agency_id')->references('id')->on('agencies')->restrictOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
        });

        Schema::table('media_upload_intents', function (Blueprint $table): void {
            $table->uuid('storage_connection_id')->nullable()->after('gallery_id');
            $table->string('target_folder_id', 191)->nullable()->after('storage_connection_id');
            $table->text('encrypted_upload_session_uri')->nullable()->after('expected_checksum');
            $table->unsignedBigInteger('uploaded_bytes')->default(0)->after('status');
            $table->string('external_file_id', 191)->nullable()->after('uploaded_bytes');
            $table->string('temp_disk', 32)->nullable()->after('external_file_id');
            $table->string('temp_storage_path', 512)->nullable()->after('temp_disk');
            $table->string('cleanup_status', 32)->default('not_needed')->after('temp_storage_path');
            $table->unsignedInteger('cleanup_attempts')->default(0)->after('cleanup_status');
            $table->string('last_error_code', 64)->nullable()->after('cleanup_attempts');

            $table->foreign(['agency_id', 'storage_connection_id'], 'media_upload_intents_connection_fk')
                ->references(['agency_id', 'id'])
                ->on('agency_storage_connections')
                ->restrictOnDelete();
        });

        Schema::table('temporary_selfies', function (Blueprint $table): void {
            $table->string('physical_cleanup_status', 32)->default('not_requested')->after('status');
            $table->unsignedInteger('cleanup_attempts')->default(0)->after('physical_cleanup_status');
            $table->string('cleanup_last_error', 64)->nullable()->after('cleanup_attempts');
            $table->timestamp('cleanup_verified_at')->nullable()->after('purged_at');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE agency_storage_connections ADD CONSTRAINT agency_storage_connections_lifecycle_gen_chk CHECK (lifecycle_generation >= 1)');
            DB::statement("ALTER TABLE media_upload_intents ADD CONSTRAINT media_upload_intents_cleanup_status_chk CHECK (cleanup_status IN ('not_needed', 'deletion_requested', 'cleanup_pending', 'cleanup_failed', 'cleanup_verified') AND uploaded_bytes >= 0 AND cleanup_attempts >= 0)");
            DB::statement("ALTER TABLE temporary_selfies ADD CONSTRAINT temporary_selfies_physical_cleanup_chk CHECK (physical_cleanup_status IN ('not_requested', 'deletion_requested', 'cleanup_pending', 'cleanup_failed', 'cleanup_verified') AND cleanup_attempts >= 0)");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE temporary_selfies DROP CONSTRAINT IF EXISTS temporary_selfies_physical_cleanup_chk');
            DB::statement('ALTER TABLE media_upload_intents DROP CONSTRAINT IF EXISTS media_upload_intents_cleanup_status_chk');
            DB::statement('ALTER TABLE agency_storage_connections DROP CONSTRAINT IF EXISTS agency_storage_connections_lifecycle_gen_chk');
        }

        Schema::table('temporary_selfies', function (Blueprint $table): void {
            $table->dropColumn([
                'physical_cleanup_status',
                'cleanup_attempts',
                'cleanup_last_error',
                'cleanup_verified_at',
            ]);
        });

        Schema::table('media_upload_intents', function (Blueprint $table): void {
            $table->dropForeign('media_upload_intents_connection_fk');
            $table->dropColumn([
                'storage_connection_id',
                'target_folder_id',
                'encrypted_upload_session_uri',
                'uploaded_bytes',
                'external_file_id',
                'temp_disk',
                'temp_storage_path',
                'cleanup_status',
                'cleanup_attempts',
                'last_error_code',
            ]);
        });

        Schema::dropIfExists('storage_oauth_states');

        Schema::table('agency_storage_connections', function (Blueprint $table): void {
            $table->dropColumn([
                'lifecycle_generation',
                'refresh_token_issued_at',
                'revoked_at',
                'last_error_code',
            ]);
        });
    }
};
