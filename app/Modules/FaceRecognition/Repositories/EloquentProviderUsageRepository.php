<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Repositories;

use App\Modules\FaceRecognition\Contracts\ProviderUsageRepository;
use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;
use App\Modules\FaceRecognition\Models\AgencyFaceQuota;
use App\Modules\FaceRecognition\Models\FaceProviderUsageLog;
use App\Modules\MediaAndGalleries\Support\MediaDatabase as DB;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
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

    public function reserveOperationUsage(
        string $agencyId,
        ?string $galleryId,
        string $provider,
        string $providerAccountNamespace,
        string $operationType,
        string $idempotencyKey,
        int $estimatedCredits,
        int $estimatedMicroUsd,
        string $pricingVersion,
        ?int $galleryIndexLimit = null,
        ?string $billingPeriod = null,
    ): FaceProviderUsageLog {
        if ($estimatedCredits < 0 || $estimatedMicroUsd < 0 || trim($idempotencyKey) === '') {
            throw new InvalidArgumentException('Usage reservation requires non-negative amounts and non-empty idempotency key.');
        }

        $period = $billingPeriod ?? now()->format('Y-m');

        return DB::transaction(function () use (
            $agencyId,
            $galleryId,
            $provider,
            $providerAccountNamespace,
            $operationType,
            $idempotencyKey,
            $estimatedCredits,
            $estimatedMicroUsd,
            $pricingVersion,
            $galleryIndexLimit,
            $period,
        ): FaceProviderUsageLog {
            /** @var ?AgencyFaceQuota $quota */
            $quota = AgencyFaceQuota::query()
                ->where('agency_id', $agencyId)
                ->where('provider', $provider)
                ->where('billing_period', $period)
                ->lockForUpdate()
                ->first();

            if ($quota === null) {
                throw new BiometricAuthorizationException('Agency biometric quota is not configured for the active billing period.');
            }

            $existing = FaceProviderUsageLog::query()
                ->where('agency_id', $agencyId)
                ->where('provider', $provider)
                ->where('operation_type', $operationType)
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                if ($existing->usage_state === 'confirmed' || $existing->usage_state === 'ambiguous') {
                    throw new BiometricAuthorizationException(sprintf(
                        'Provider usage operation [%s] is already %s and cannot be automatically re-executed.',
                        $operationType,
                        $existing->usage_state,
                    ));
                }

                if ($existing->usage_state === 'reserved') {
                    throw new BiometricAuthorizationException(sprintf(
                        'Provider usage operation [%s] already holds an active reservation.',
                        $operationType,
                    ));
                }

                // Released reservation being retried: revalidate current quota before atomically re-reserving.
                $this->assertQuotaPermitsReservation(
                    agencyId: $agencyId,
                    galleryId: $galleryId,
                    provider: $provider,
                    operationType: $operationType,
                    quota: $quota,
                    estimatedCredits: $estimatedCredits,
                    galleryIndexLimit: $galleryIndexLimit,
                );

                $existing->forceFill([
                    'credits_used' => $estimatedCredits,
                    'credits_reserved' => $estimatedCredits,
                    'estimated_micro_usd' => $estimatedMicroUsd,
                    'http_status_band' => 'pending',
                    'usage_state' => 'reserved',
                    'operation_phase' => 'reserved_not_transmitted',
                    'billing_period' => $period,
                    'pricing_version' => substr($pricingVersion, 0, 48),
                    'attempts' => ((int) $existing->attempts) + 1,
                    'recorded_at' => now(),
                ])->save();

                $this->incrementQuotaUsage($quota, $operationType, $estimatedCredits);

                return $existing->fresh();
            }

            $this->assertQuotaPermitsReservation(
                agencyId: $agencyId,
                galleryId: $galleryId,
                provider: $provider,
                operationType: $operationType,
                quota: $quota,
                estimatedCredits: $estimatedCredits,
                galleryIndexLimit: $galleryIndexLimit,
            );

            try {
                $log = DB::transaction(static fn (): FaceProviderUsageLog => FaceProviderUsageLog::query()->create([
                    'agency_id' => $agencyId,
                    'gallery_id' => $galleryId,
                    'provider' => $provider,
                    'provider_account_namespace' => $providerAccountNamespace,
                    'operation_type' => $operationType,
                    'idempotency_key' => $idempotencyKey,
                    'credits_used' => $estimatedCredits,
                    'credits_reserved' => $estimatedCredits,
                    'estimated_micro_usd' => $estimatedMicroUsd,
                    'http_status_band' => 'pending',
                    'usage_state' => 'reserved',
                    'operation_phase' => 'reserved_not_transmitted',
                    'billing_period' => $period,
                    'pricing_version' => substr($pricingVersion, 0, 48),
                    'attempts' => 1,
                    'recorded_at' => now(),
                ]));
            } catch (QueryException) {
                $winner = FaceProviderUsageLog::query()
                    ->where('agency_id', $agencyId)
                    ->where('provider', $provider)
                    ->where('operation_type', $operationType)
                    ->where('idempotency_key', $idempotencyKey)
                    ->lockForUpdate()
                    ->firstOrFail();

                throw new BiometricAuthorizationException(sprintf(
                    'Concurrent usage reservation already [%s] for idempotency key.',
                    $winner->usage_state,
                ));
            }

            $this->incrementQuotaUsage($quota, $operationType, $estimatedCredits);

            return $log;
        });
    }

    public function markOperationDispatched(
        string $agencyId,
        string $usageLogId,
    ): FaceProviderUsageLog {
        return DB::transaction(function () use ($agencyId, $usageLogId): FaceProviderUsageLog {
            $log = FaceProviderUsageLog::query()
                ->where('agency_id', $agencyId)
                ->where('id', $usageLogId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($log->usage_state !== 'reserved') {
                throw new BiometricAuthorizationException(sprintf(
                    'Cannot dispatch provider call from usage_state [%s].',
                    $log->usage_state,
                ));
            }

            $log->forceFill([
                'operation_phase' => 'provider_dispatched',
            ])->save();

            return $log->fresh();
        });
    }

    public function confirmReservedUsage(
        string $agencyId,
        string $usageLogId,
        int $confirmedCredits,
        int $confirmedMicroUsd,
        ?int $providerCreditsRemaining = null,
        string $httpStatusBand = '2xx',
        string $operationPhase = 'completed',
    ): FaceProviderUsageLog {
        return DB::transaction(function () use (
            $agencyId,
            $usageLogId,
            $confirmedCredits,
            $confirmedMicroUsd,
            $providerCreditsRemaining,
            $httpStatusBand,
            $operationPhase,
        ): FaceProviderUsageLog {
            $log = FaceProviderUsageLog::query()
                ->where('agency_id', $agencyId)
                ->where('id', $usageLogId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($log->usage_state === 'confirmed') {
                if ($operationPhase !== $log->operation_phase) {
                    $log->forceFill(['operation_phase' => $operationPhase])->save();
                }

                return $log->fresh();
            }

            if ($log->usage_state === 'released') {
                throw new BiometricAuthorizationException('Cannot confirm an already released provider usage reservation.');
            }

            $creditDelta = $confirmedCredits - (int) $log->credits_used;
            if ($creditDelta !== 0) {
                $period = $log->billing_period ?? CarbonImmutable::parse($log->recorded_at)->format('Y-m');
                $quota = AgencyFaceQuota::query()
                    ->where('agency_id', $agencyId)
                    ->where('provider', $log->provider)
                    ->where('billing_period', $period)
                    ->lockForUpdate()
                    ->first();

                if ($quota !== null) {
                    $quota->forceFill([
                        'monthly_credit_used' => max(0, ((int) $quota->monthly_credit_used) + $creditDelta),
                    ])->save();
                }
            }

            $log->forceFill([
                'credits_used' => max(0, $confirmedCredits),
                'credits_reserved' => 0,
                'estimated_micro_usd' => max(0, $confirmedMicroUsd),
                'http_status_band' => substr($httpStatusBand, 0, 16),
                'usage_state' => 'confirmed',
                'operation_phase' => $operationPhase,
                'provider_credits_remaining' => $providerCreditsRemaining,
            ])->save();

            return $log->fresh();
        });
    }

    public function markPostProviderPersistenceFailed(
        string $agencyId,
        string $usageLogId,
        string $httpStatusBand = '2xx',
    ): FaceProviderUsageLog {
        return DB::transaction(function () use ($agencyId, $usageLogId, $httpStatusBand): FaceProviderUsageLog {
            $log = FaceProviderUsageLog::query()
                ->where('agency_id', $agencyId)
                ->where('id', $usageLogId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($log->usage_state === 'released') {
                throw new BiometricAuthorizationException('Post-provider usage log was already released unexpectedly.');
            }

            $log->forceFill([
                'credits_reserved' => 0,
                'http_status_band' => substr($httpStatusBand, 0, 16),
                'usage_state' => 'confirmed',
                'operation_phase' => 'provider_success_persistence_failed',
            ])->save();

            return $log->fresh();
        });
    }

    public function markUsageAmbiguous(
        string $agencyId,
        string $usageLogId,
        string $httpStatusBand = '409',
    ): FaceProviderUsageLog {
        return DB::transaction(function () use ($agencyId, $usageLogId, $httpStatusBand): FaceProviderUsageLog {
            $log = FaceProviderUsageLog::query()
                ->where('agency_id', $agencyId)
                ->where('id', $usageLogId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($log->usage_state === 'confirmed' || $log->usage_state === 'released') {
                return $log;
            }

            $log->forceFill([
                'credits_reserved' => 0,
                'http_status_band' => substr($httpStatusBand, 0, 16),
                'usage_state' => 'ambiguous',
                'operation_phase' => 'provider_outcome_unknown',
            ])->save();

            return $log->fresh();
        });
    }

    public function releaseReservedUsage(
        string $agencyId,
        string $usageLogId,
        string $httpStatusBand = '4xx',
    ): FaceProviderUsageLog {
        return DB::transaction(function () use ($agencyId, $usageLogId, $httpStatusBand): FaceProviderUsageLog {
            $log = FaceProviderUsageLog::query()
                ->where('agency_id', $agencyId)
                ->where('id', $usageLogId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($log->usage_state !== 'reserved'
                || in_array($log->operation_phase, ['provider_success_confirmed', 'provider_success_persistence_failed', 'completed'], true)) {
                return $log;
            }

            $period = $log->billing_period ?? CarbonImmutable::parse($log->recorded_at)->format('Y-m');
            $quota = AgencyFaceQuota::query()
                ->where('agency_id', $agencyId)
                ->where('provider', $log->provider)
                ->where('billing_period', $period)
                ->lockForUpdate()
                ->first();

            if ($quota !== null) {
                $updates = [
                    'monthly_credit_used' => max(0, ((int) $quota->monthly_credit_used) - (int) $log->credits_used),
                ];
                if ($log->operation_type === 'index_photo') {
                    $updates['monthly_index_used'] = max(0, ((int) $quota->monthly_index_used) - 1);
                } elseif ($log->operation_type === 'search_selfie') {
                    $updates['monthly_search_used'] = max(0, ((int) $quota->monthly_search_used) - 1);
                }
                $quota->forceFill($updates)->save();
            }

            $log->forceFill([
                'credits_used' => 0,
                'credits_reserved' => 0,
                'estimated_micro_usd' => 0,
                'http_status_band' => substr($httpStatusBand, 0, 16),
                'usage_state' => 'released',
                'operation_phase' => 'confirmed_uncharged_failure',
            ])->save();

            return $log->fresh();
        });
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
                $log = DB::transaction(static fn (): FaceProviderUsageLog => FaceProviderUsageLog::query()->create([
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
                ]));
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

    private function assertQuotaPermitsReservation(
        string $agencyId,
        ?string $galleryId,
        string $provider,
        string $operationType,
        AgencyFaceQuota $quota,
        int $estimatedCredits,
        ?int $galleryIndexLimit,
    ): void {
        if ($operationType === 'index_photo') {
            if ((int) $quota->monthly_index_limit <= 0 || ((int) $quota->monthly_index_used + 1) > (int) $quota->monthly_index_limit) {
                throw new BiometricAuthorizationException('Agency monthly face-indexing quota exceeded.');
            }

            if ($galleryId !== null && $galleryIndexLimit !== null) {
                $galleryUsed = FaceProviderUsageLog::query()
                    ->where('agency_id', $agencyId)
                    ->where('gallery_id', $galleryId)
                    ->where('provider', $provider)
                    ->where('operation_type', 'index_photo')
                    ->whereIn('usage_state', ['reserved', 'confirmed', 'ambiguous'])
                    ->count();

                if ($galleryUsed >= $galleryIndexLimit) {
                    throw new BiometricAuthorizationException('Gallery face-indexing quota limit reached.');
                }
            }
        } elseif ($operationType === 'search_selfie') {
            if ((int) $quota->monthly_search_limit <= 0 || ((int) $quota->monthly_search_used + 1) > (int) $quota->monthly_search_limit) {
                throw new BiometricAuthorizationException('Agency monthly face-search quota exceeded.');
            }
        }

        if ((int) $quota->monthly_credit_limit <= 0 || ((int) $quota->monthly_credit_used + $estimatedCredits) > (int) $quota->monthly_credit_limit) {
            throw new BiometricAuthorizationException('Agency monthly biometric credit ceiling exceeded.');
        }
    }

    private function incrementQuotaUsage(AgencyFaceQuota $quota, string $operationType, int $estimatedCredits): void
    {
        $updates = [
            'monthly_credit_used' => ((int) $quota->monthly_credit_used) + $estimatedCredits,
        ];
        if ($operationType === 'index_photo') {
            $updates['monthly_index_used'] = ((int) $quota->monthly_index_used) + 1;
        } elseif ($operationType === 'search_selfie') {
            $updates['monthly_search_used'] = ((int) $quota->monthly_search_used) + 1;
        }
        $quota->forceFill($updates)->save();
    }
}
