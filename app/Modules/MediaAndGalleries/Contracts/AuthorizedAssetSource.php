<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Contracts;

use App\Modules\MediaAndGalleries\DTOs\AuthorizedGalleryAsset;
use App\Modules\MediaAndGalleries\DTOs\AuthorizedGalleryPage;
use App\Modules\MediaAndGalleries\DTOs\GalleryAccessContext;
use App\Modules\MediaAndGalleries\DTOs\IndexableAssetDescriptor;
use App\Modules\MediaAndGalleries\DTOs\PrivateAssetHandle;

interface AuthorizedAssetSource
{
    /** @return list<IndexableAssetDescriptor> */
    public function listIndexableAssets(string $agencyId, string $galleryId, int $offset, int $limit): array;

    public function openPrivateStream(string $agencyId, string $galleryId, string $assetId, int $assetVersion): PrivateAssetHandle;

    public function paginatePublishedAssets(GalleryAccessContext $context, int $page = 1, int $perPage = 20): AuthorizedGalleryPage;

    /**
     * @param  list<string>  $assetIds
     * @return list<AuthorizedGalleryAsset>
     */
    public function filterAuthorizedPublishedAssets(GalleryAccessContext $context, array $assetIds): array;

    public function assertAssetEligibleForBiometricIndexing(
        string $agencyId,
        string $galleryId,
        string $assetId,
        int $assetVersion,
    ): void;
}
