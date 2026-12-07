<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Contracts;

use App\Modules\MediaAndGalleries\Models\GalleryAsset;
use App\Modules\MediaAndGalleries\Models\MediaUploadIntent;
use DateTimeImmutable;

interface AssetRegistrationRepository
{
    public function registerExternalAsset(
        string $agencyId,
        string $galleryId,
        string $storageConnectionId,
        string $sourceKind,
        string $externalFileId,
        string $originalFilename,
        string $mimeType,
        int $byteSize,
        string $contentChecksum,
        ?int $width = null,
        ?int $height = null,
        ?string $externalRevisionId = null,
        ?string $privateStoragePath = null,
        string $publicationStatus = 'published',
        ?string $externalParentFolderId = null,
    ): GalleryAsset;

    public function createOrReuseUploadIntent(
        string $agencyId,
        string $galleryId,
        string $idempotencyKey,
        string $originalFilename,
        string $mimeType,
        int $expectedByteSize,
        string $expectedChecksum,
        ?int $initiatedByUserId = null,
        ?DateTimeImmutable $expiresAt = null,
    ): MediaUploadIntent;

    public function finalizeDirectUpload(
        string $agencyId,
        string $galleryId,
        string $uploadIntentId,
        string $disk,
        string $relativePath,
        string $publicationStatus = 'published',
    ): GalleryAsset;
}
