<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Contracts;

/**
 * Narrow M06 public boundary consulted by M07 before preparing future Phase F indexing work.
 */
interface BiometricExclusionPolicy
{
    public function isAssetExcludedFromIndexing(
        string $agencyId,
        string $galleryId,
        string $assetId,
        int $assetVersion,
        ?string $collectionId = null,
    ): bool;

    /**
     * Batch-evaluate exclusions for a map of gallery_asset_id => asset_version.
     *
     * @param  array<string, int>  $assetVersionsByAssetId
     * @return array<string, true> Keys formatted as "assetId:assetVersion" for excluded pairs.
     */
    public function filterExcludedAssetVersions(
        string $agencyId,
        string $galleryId,
        array $assetVersionsByAssetId,
        ?string $collectionId = null,
    ): array;
}
