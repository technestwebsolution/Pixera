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
        Schema::table('face_search_sessions', function (Blueprint $table): void {
            $table->string('selfie_digest', 64)->nullable()->after('idempotency_key');
            $table->string('execution_phase', 48)->nullable()->after('status');
            $table->string('execution_claim_token', 64)->nullable()->after('usage_status');
            $table->unsignedInteger('execution_claim_generation')->default(0)->after('execution_claim_token');
            $table->string('execution_claimed_by', 128)->nullable()->after('execution_claim_generation');
            $table->timestamp('execution_lease_expires_at')->nullable()->after('execution_claimed_by');

            $table->dropUnique('face_search_sessions_subject_idempotency_unique');
            $table->unique(
                [
                    'agency_id',
                    'gallery_id',
                    'subject_id',
                    'grant_id',
                    'consent_id',
                    'collection_id',
                    'index_generation',
                    'idempotency_key',
                ],
                'face_search_sessions_scoped_idempotency_unique',
            );
        });

        Schema::table('face_provider_usage_logs', function (Blueprint $table): void {
            $table->string('operation_phase', 48)->nullable()->after('usage_state');
            $table->string('billing_period', 7)->nullable()->after('operation_phase');
            $table->unsignedInteger('credits_reserved')->default(0)->after('credits_used');
        });

        $existingLogs = DB::table('face_provider_usage_logs')
            ->select(['id', 'recorded_at', 'usage_state', 'credits_used'])
            ->get();

        foreach ($existingLogs as $row) {
            $recordedAt = is_string($row->recorded_at) ? substr($row->recorded_at, 0, 7) : now()->format('Y-m');
            $phase = match ($row->usage_state) {
                'reserved' => 'reserved_not_transmitted',
                'confirmed' => 'completed',
                'ambiguous' => 'provider_outcome_unknown',
                'released' => 'confirmed_uncharged_failure',
                default => null,
            };

            DB::table('face_provider_usage_logs')
                ->where('id', $row->id)
                ->update([
                    'billing_period' => $recordedAt,
                    'operation_phase' => $phase,
                    'credits_reserved' => $row->usage_state === 'reserved' ? (int) $row->credits_used : 0,
                ]);
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE face_search_sessions ADD CONSTRAINT face_search_sessions_exec_phase_chk CHECK (execution_phase IS NULL OR execution_phase IN ('idle', 'claiming', 'reserved_not_transmitted', 'provider_dispatched', 'provider_outcome_unknown', 'provider_success_confirmed', 'provider_success_persistence_failed', 'completed', 'cancelled', 'confirmed_uncharged_failure'))");
            DB::statement('ALTER TABLE face_search_sessions ADD CONSTRAINT face_search_sessions_claim_gen_chk CHECK (execution_claim_generation >= 0)');
            DB::statement("ALTER TABLE face_provider_usage_logs ADD CONSTRAINT face_provider_usage_logs_phase_chk CHECK (operation_phase IS NULL OR operation_phase IN ('reserved_not_transmitted', 'provider_dispatched', 'provider_outcome_unknown', 'provider_success_confirmed', 'provider_success_persistence_failed', 'completed', 'confirmed_uncharged_failure'))");
            DB::statement('ALTER TABLE face_provider_usage_logs ADD CONSTRAINT face_provider_usage_logs_reserved_chk CHECK (credits_reserved >= 0)');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE face_provider_usage_logs DROP CONSTRAINT IF EXISTS face_provider_usage_logs_reserved_chk');
            DB::statement('ALTER TABLE face_provider_usage_logs DROP CONSTRAINT IF EXISTS face_provider_usage_logs_phase_chk');
            DB::statement('ALTER TABLE face_search_sessions DROP CONSTRAINT IF EXISTS face_search_sessions_claim_gen_chk');
            DB::statement('ALTER TABLE face_search_sessions DROP CONSTRAINT IF EXISTS face_search_sessions_exec_phase_chk');
        }

        Schema::table('face_provider_usage_logs', function (Blueprint $table): void {
            $table->dropColumn(['operation_phase', 'billing_period', 'credits_reserved']);
        });

        Schema::table('face_search_sessions', function (Blueprint $table): void {
            $table->dropUnique('face_search_sessions_scoped_idempotency_unique');
            $table->unique(
                ['agency_id', 'gallery_id', 'subject_id', 'idempotency_key'],
                'face_search_sessions_subject_idempotency_unique',
            );
            $table->dropColumn([
                'selfie_digest',
                'execution_phase',
                'execution_claim_token',
                'execution_claim_generation',
                'execution_claimed_by',
                'execution_lease_expires_at',
            ]);
        });
    }
};
