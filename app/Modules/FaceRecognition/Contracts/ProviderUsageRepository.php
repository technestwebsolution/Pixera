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
