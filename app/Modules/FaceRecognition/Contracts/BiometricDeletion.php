<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Contracts;

use App\Modules\FaceRecognition\DTOs\DeletionStatusResult;
use App\Modules\MediaAndGalleries\DTOs\GalleryAccessContext;

interface BiometricDeletion
{
    public function requestSubjectErasure(GalleryAccessContext $context): string;

    public function deletionStatus(GalleryAccessContext $context, string $deletionId): DeletionStatusResult;
}
