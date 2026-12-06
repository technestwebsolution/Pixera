<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Contracts;

use App\Modules\FaceRecognition\Models\AgencyFaceQuota;
use App\Modules\FaceRecognition\Models\FaceProviderUsageLog;

interface ProviderUsageRepository
{
    public function upsertMonthlyQuota(
        string $agencyId,
        string $provider,
        string $billingPeriod,
        int $monthlyIndexLimit,
        int $monthlySearchLimit,
        int $monthlyCreditLimit,
    ): AgencyFaceQuota;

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
    ): FaceProviderUsageLog;

    public function markOperationDispatched(
        string $agencyId,
        string $usageLogId,
    ): FaceProviderUsageLog;

    public function confirmReservedUsage(
        string $agencyId,
        string $usageLogId,
        int $confirmedCredits,
        int $confirmedMicroUsd,
        ?int $providerCreditsRemaining = null,
        string $httpStatusBand = '2xx',
        string $operationPhase = 'completed',
    ): FaceProviderUsageLog;

    public function markPostProviderPersistenceFailed(
        string $agencyId,
        string $usageLogId,
        string $httpStatusBand = '2xx',
    ): FaceProviderUsageLog;

    public function markUsageAmbiguous(
        string $agencyId,
        string $usageLogId,
        string $httpStatusBand = '409',
    ): FaceProviderUsageLog;

    public function releaseReservedUsage(
        string $agencyId,
        string $usageLogId,
        string $httpStatusBand = '4xx',
    ): FaceProviderUsageLog;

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
    ): FaceProviderUsageLog;
}
