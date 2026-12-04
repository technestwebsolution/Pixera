<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Contracts;

use App\Modules\FaceRecognition\Enums\AssetIndexStatus;
use App\Modules\FaceRecognition\Models\FaceAssetIndexState;

interface FaceIndexingRepository
{
    public function upsertIndexState(
        string $agencyId,
        string $galleryId,
        string $collectionId,
        string $galleryAssetId,
        int $assetVersion,
        string $providerPhotoId,
        AssetIndexStatus $status = AssetIndexStatus::Pending,
    ): FaceAssetIndexState;

    /**
     * @param  list<string>  $providerFaceIds
     */
    public function markIndexed(
        string $agencyId,
        string $indexStateId,
        int $facesDetectedCount,
        array $providerFaceIds = [],
    ): FaceAssetIndexState;

    public function markVersionStale(
        string $agencyId,
        string $galleryId,
        string $galleryAssetId,
        int $priorVersion,
    ): int;
}
