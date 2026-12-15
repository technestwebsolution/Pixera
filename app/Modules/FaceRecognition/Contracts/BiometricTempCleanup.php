<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Contracts;

/**
 * Contract owning biometric temporary selfie file purge lifecycle in M07,
 * invoked by M06 scheduled cleanup without exposing M07 models inside M06.
 */
interface BiometricTempCleanup
{
    public function purgeSubjectSelfies(string $agencyId, string $galleryId, string $subjectId): void;

    public function purgeGrantSelfies(string $agencyId, string $galleryId, string $subjectId, string $grantId): void;

    /**
     * @return array{attempted: int, verified: int, failed: int}
     */
    public function retryFailedSelfieCleanups(?string $agencyId = null, int $maxAttempts = 5): array;
}
