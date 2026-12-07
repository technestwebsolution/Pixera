<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Contracts;

use App\Modules\MediaAndGalleries\DTOs\GalleryAccessContext;

interface ConsentLifecycle
{
    public function hasActiveConsent(GalleryAccessContext $context): bool;

    public function assertActiveConsent(GalleryAccessContext $context): void;
}
