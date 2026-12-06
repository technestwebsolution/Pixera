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
            $table->timestamp('expires_at')->nullable()->after('published_at');
        });

        Schema::table('face_search_sessions', function (Blueprint $table): void {
            $table->string('model_version', 64)->nullable()->after('provider_account_namespace');
            $table->string('threshold_config_version', 48)->nullable()->after('model_version');
            $table->decimal('threshold_used', 5, 4)->nullable()->after('threshold_config_version');
            $table->string('usage_status', 32)->nullable()->after('match_count');
            $table->boolean('provider_truncated')->default(false)->after('usage_status');
            $table->json('timing_metrics')->nullable()->after('provider_truncated');
            $table->timestamp('cancelled_at')->nullable()->after('completed_at');

            $table->index(
                ['agency_id', 'gallery_id', 'subject_id', 'status', 'completed_at'],
                'face_search_sessions_active_subject_idx',
            );
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE face_search_sessions DROP CONSTRAINT IF EXISTS face_search_sessions_status_chk');
            DB::statement("ALTER TABLE face_search_sessions ADD CONSTRAINT face_search_sessions_status_chk CHECK (status IN ('queued', 'running', 'succeeded', 'no_face', 'low_quality_selfie', 'multi_face', 'no_match', 'low_confidence', 'failed', 'cancelled', 'expired') AND index_generation >= 1 AND lifecycle_generation >= 1 AND match_count >= 0)");
            DB::statement("ALTER TABLE face_search_sessions ADD CONSTRAINT face_search_sessions_usage_chk CHECK (usage_status IS NULL OR usage_status IN ('reserved', 'confirmed', 'ambiguous', 'released', 'not_charged'))");
            DB::statement('ALTER TABLE face_search_sessions ADD CONSTRAINT face_search_sessions_threshold_chk CHECK (threshold_used IS NULL OR (threshold_used >= 0 AND threshold_used <= 1))');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE face_search_sessions DROP CONSTRAINT IF EXISTS face_search_sessions_threshold_chk');
            DB::statement('ALTER TABLE face_search_sessions DROP CONSTRAINT IF EXISTS face_search_sessions_usage_chk');
            DB::statement('ALTER TABLE face_search_sessions DROP CONSTRAINT IF EXISTS face_search_sessions_status_chk');
            DB::statement("ALTER TABLE face_search_sessions ADD CONSTRAINT face_search_sessions_status_chk CHECK (status IN ('queued', 'running', 'succeeded', 'no_face', 'no_match', 'low_confidence', 'failed', 'cancelled', 'expired') AND index_generation >= 1 AND lifecycle_generation >= 1 AND match_count >= 0)");
        }

        Schema::table('face_search_sessions', function (Blueprint $table): void {
            $table->dropIndex('face_search_sessions_active_subject_idx');
            $table->dropColumn([
                'model_version',
                'threshold_config_version',
                'threshold_used',
                'usage_status',
                'provider_truncated',
                'timing_metrics',
                'cancelled_at',
            ]);
        });

        Schema::table('galleries', function (Blueprint $table): void {
            $table->dropColumn(['expires_at']);
        });
    }
};
