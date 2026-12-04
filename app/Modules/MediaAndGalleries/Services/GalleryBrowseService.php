<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Services;

use App\Modules\MediaAndGalleries\Contracts\AuthorizedAssetSource;
use App\Modules\MediaAndGalleries\Contracts\GalleryAccess;
use App\Modules\MediaAndGalleries\DTOs\AuthorizedGalleryPage;
use App\Modules\MediaAndGalleries\DTOs\GalleryAccessContext;
use App\Modules\MediaAndGalleries\Enums\GalleryAccessMode;
use InvalidArgumentException;
use RuntimeException;

/**
 * Serves Full Gallery views without requiring biometric consent, selfies, face matches,
 * or an available face-recognition provider.
 */
final class GalleryBrowseService
{
    public function __construct(
        private readonly GalleryAccess $galleryAccess,
        private readonly AuthorizedAssetSource $assetSource,
    ) {}

    public function browseFullGallery(GalleryAccessContext $context, int $page = 1, int $perPage = 20): AuthorizedGalleryPage
    {
        if ($page < 1 || $perPage < 1 || $perPage > 50) {
            throw new InvalidArgumentException('Invalid gallery page bounds.');
        }
        if ($context->accessMode !== GalleryAccessMode::Full) {
            throw new RuntimeException('Full Gallery mode is required for full gallery browsing.');
        }

        $this->galleryAccess->assertSubjectEligible($context);

        return $this->assetSource->paginatePublishedAssets($context, $page, $perPage);
    }
}
