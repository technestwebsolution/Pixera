<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Contracts;

use App\Modules\FaceRecognition\DTOs\IndexedAssetMapping;
use App\Modules\FaceRecognition\Models\FaceCollection;

interface FaceCollectionRepository
{
    public function findActiveCollection(
        string $agencyId,
        string $galleryId,
        string $provider,
        string $providerAccountNamespace,
    ): ?FaceCollection;

    public function createOrReuseActiveCollection(
        string $agencyId,
        string $galleryId,
        string $provider,
        string $providerAccountNamespace,
        string $externalCollectionId,
    ): FaceCollection;

    public function advanceGenerationAndReplace(
        string $agencyId,
        string $galleryId,
        string $provider,
        string $providerAccountNamespace,
        string $newExternalCollectionId,
    ): FaceCollection;

    public function resolveIndexedAssetMapping(
        string $provider,
        string $providerAccountNamespace,
        string $externalCollectionId,
        string $providerPhotoId,
    ): ?IndexedAssetMapping;

    /**
     * Resolve multiple provider photo IDs within an active collection using batched queries.
     *
     * @param  list<string>  $providerPhotoIds
     * @return array<string, IndexedAssetMapping>
     */
    public function resolveIndexedAssetMappingsBatch(
        FaceCollection $collection,
        array $providerPhotoIds,
    ): array;
}
