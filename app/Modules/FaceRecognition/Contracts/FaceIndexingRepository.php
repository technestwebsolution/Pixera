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
        ?string $operationId = null,
        ?string $idempotencyKey = null,
    ): FaceAssetIndexState;

    public function claimForProcessing(
        string $agencyId,
        string $indexStateId,
        string $workerIdentifier,
        int $leaseTtlSeconds = 120,
    ): ?FaceAssetIndexState;

    /**
     * @param  list<string>  $providerFaceIds
     */
    public function markIndexed(
        string $agencyId,
        string $indexStateId,
        int $facesDetectedCount,
        array $providerFaceIds = [],
        ?int $indexedFaceCount = null,
        int $rejectedFaceCount = 0,
        ?string $modelVersion = null,
        ?string $expectedClaimToken = null,
        ?int $expectedClaimGeneration = null,
    ): FaceAssetIndexState;

    public function markFailure(
        string $agencyId,
        string $indexStateId,
        string $errorCode,
        bool $reconciliationRequired = false,
        ?string $expectedClaimToken = null,
        ?int $expectedClaimGeneration = null,
    ): FaceAssetIndexState;

    public function markExcludedOrDeleted(
        string $agencyId,
        string $galleryId,
        string $galleryAssetId,
        int $assetVersion,
        AssetIndexStatus $status,
        ?string $errorCode = null,
    ): int;

    public function markVersionStale(
        string $agencyId,
        string $galleryId,
        string $galleryAssetId,
        int $priorVersion,
    ): int;

    /**
     * @return array{
     *     pending: int,
     *     processing: int,
     *     indexed: int,
     *     no_faces: int,
     *     rejected_quality: int,
     *     failed: int,
     *     reconciliation_required: int,
     *     excluded: int,
     *     deleted: int,
     *     stale: int
     * }
     */
    public function galleryStateCounts(string $agencyId, string $galleryId, int $activeIndexGeneration): array;

    /**
     * @return array{
     *     counts: array{
     *         pending: int,
     *         processing: int,
     *         indexed: int,
     *         no_faces: int,
     *         rejected_quality: int,
     *         failed: int,
     *         reconciliation_required: int,
     *         excluded: int,
     *         deleted: int,
     *         stale: int
     *     },
     *     usage: array{
     *         estimated_credits: int,
     *         estimated_micro_usd: int,
     *         monthly_index_used: int,
     *         monthly_index_limit: int
     *     }
     * }
     */
    public function getGalleryDashboardMetrics(
        string $agencyId,
        string $galleryId,
        string $provider,
        int $activeIndexGeneration,
    ): array;

    public function isAssetIndexTerminalOrReconciling(
        string $agencyId,
        string $galleryId,
        string $galleryAssetId,
        int $assetVersion,
    ): bool;

    /**
     * @return list<array{gallery_asset_id: string, asset_version: int}>
     */
    public function listRetryableFailedAssets(string $agencyId, string $galleryId): array;
}
