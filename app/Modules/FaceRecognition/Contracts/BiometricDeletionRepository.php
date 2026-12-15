<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Contracts;

use App\Modules\FaceRecognition\DTOs\DeletionStatusResult;
use App\Modules\FaceRecognition\Enums\DeletionMode;
use App\Modules\FaceRecognition\Enums\DeletionPhase;
use App\Modules\FaceRecognition\Models\BiometricDeletionRecord;
use App\Modules\MediaAndGalleries\DTOs\GalleryAccessContext;

interface BiometricDeletionRepository
{
    public function requestSubjectErasure(
        GalleryAccessContext $context,
        DeletionMode $mode = DeletionMode::Immediate,
    ): BiometricDeletionRecord;

    public function requestCollectionErasure(
        string $agencyId,
        string $galleryId,
        string $collectionId,
        DeletionMode $mode = DeletionMode::Immediate,
    ): BiometricDeletionRecord;

    public function markVerifiedZero(
        string $agencyId,
        string $deletionId,
        DeletionStatusResult $evidence,
    ): BiometricDeletionRecord;

    public function transitionPhase(
        string $agencyId,
        string $deletionId,
        DeletionPhase $phase,
        ?string $failureCode = null,
    ): BiometricDeletionRecord;
}
