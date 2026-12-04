<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Contracts;

use App\Modules\MediaAndGalleries\DTOs\GalleryAccessContext;
use App\Modules\MediaAndGalleries\DTOs\GalleryAccessRequest;

interface GalleryAccess
{
    public function authorize(GalleryAccessRequest $request): GalleryAccessContext;

    public function assertSubjectEligible(GalleryAccessContext $context): void;
}
