<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Repositories;

use App\Modules\FaceRecognition\Contracts\ProviderUsageRepository;
use App\Modules\FaceRecognition\Models\AgencyFaceQuota;
use App\Modules\FaceRecognition\Models\FaceProviderUsageLog;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class EloquentProviderUsageRepository implements ProviderUsageRepository
{
    public function upsertMonthlyQuota(
        string $agencyId,
        string $provider,
        string $billingPeriod,
        int $monthlyIndexLimit,
        int $monthlySearchLimit,
        int $monthlyCreditLimit,
    ): AgencyFaceQuota {
        return AgencyFaceQuota::query()->updateOrCreate(
            [
                'agency_id' => $agencyId,
                'provider' => $provider,
                'billing_period' => $billingPeriod,
            ],
            [
                'monthly_index_limit' => $monthlyIndexLimit,
                'monthly_search_limit' => $monthlySearchLimit,
                'monthly_credit_limit' => $monthlyCreditLimit,
            ],
        );
    }

    public function recordIdempotentUsage(
        string $agencyId,
        ?string $galleryId,
        string $provider,
        string $providerAccountNamespace,
        string $operationType,
        string $idempotencyKey,
        int $creditsUsed,
        int $estimatedMicroUsd,
        string $httpStatusBand = '2xx',
        ?string $billingPeriod = null,
    ): FaceProviderUsageLog {
        if ($creditsUsed < 0 || $estimatedMicroUsd < 0) {
            throw new InvalidArgumentException('Usage credits and micro-USD amounts must be non-negative integers.');
        }

        $period = $billingPeriod ?? now()->format('Y-m');

        return DB::transaction(function () use (
            $agencyId,
            $galleryId,
            $provider,
            $providerAccountNamespace,
            $operationType,
            $idempotencyKey,
            $creditsUsed,
            $estimatedMicroUsd,
            $httpStatusBand,
            $period,
        ): FaceProviderUsageLog {
            $existing = FaceProviderUsageLog::query()
                ->where('agency_id', $agencyId)
                ->where('provider', $provider)
                ->where('operation_type', $operationType)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing !== null) {
                $existing->increment('attempts');

                return $existing->fresh();
            }

            try {
                $log = FaceProviderUsageLog::query()->create([
                    'agency_id' => $agencyId,
                    'gallery_id' => $galleryId,
                    'provider' => $provider,
                    'provider_account_namespace' => $providerAccountNamespace,
                    'operation_type' => $operationType,
                    'idempotency_key' => $idempotencyKey,
                    'credits_used' => $creditsUsed,
                    'estimated_micro_usd' => $estimatedMicroUsd,
                    'http_status_band' => $httpStatusBand,
                    'attempts' => 1,
                    'recorded_at' => now(),
                ]);
            } catch (QueryException) {
                $winner = FaceProviderUsageLog::query()
                    ->where('agency_id', $agencyId)
                    ->where('provider', $provider)
                    ->where('operation_type', $operationType)
                    ->where('idempotency_key', $idempotencyKey)
                    ->firstOrFail();

                $winner->increment('attempts');

                return $winner->fresh();
            }

            $quota = AgencyFaceQuota::query()->firstOrCreate(
                [
                    'agency_id' => $agencyId,
                    'provider' => $provider,
                    'billing_period' => $period,
                ],
                [
                    'monthly_index_limit' => 0,
                    'monthly_index_used' => 0,
                    'monthly_search_limit' => 0,
                    'monthly_search_used' => 0,
                    'monthly_credit_limit' => 0,
                    'monthly_credit_used' => 0,
                ],
            );

            $updates = [
                'monthly_credit_used' => ((int) $quota->monthly_credit_used) + $creditsUsed,
            ];

            if ($operationType === 'index_photo') {
                $updates['monthly_index_used'] = ((int) $quota->monthly_index_used) + 1;
            } elseif ($operationType === 'search_selfie') {
                $updates['monthly_search_used'] = ((int) $quota->monthly_search_used) + 1;
            }

            $quota->forceFill($updates)->save();

            return $log;
        });
    }
}
