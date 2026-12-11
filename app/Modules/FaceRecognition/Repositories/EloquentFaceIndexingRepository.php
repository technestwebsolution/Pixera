<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Repositories;

use App\Modules\FaceRecognition\Contracts\FaceIndexingRepository;
use App\Modules\FaceRecognition\Enums\AssetIndexStatus;
use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;
use App\Modules\FaceRecognition\Models\AgencyFaceQuota;
use App\Modules\FaceRecognition\Models\FaceAssetIndexState;
use App\Modules\FaceRecognition\Models\FaceCollection;
use App\Modules\FaceRecognition\Models\FaceProviderReference;
use App\Modules\FaceRecognition\Models\FaceProviderUsageLog;
use App\Modules\MediaAndGalleries\Models\GalleryAsset;
use App\Modules\MediaAndGalleries\Support\MediaDatabase as DB;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;

final class EloquentFaceIndexingRepository implements FaceIndexingRepository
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
    ): FaceAssetIndexState {
        return DB::transaction(function () use (
            $agencyId,
            $galleryId,
            $collectionId,
            $galleryAssetId,
            $assetVersion,
            $providerPhotoId,
            $status,
            $operationId,
            $idempotencyKey,
        ): FaceAssetIndexState {
            $collection = FaceCollection::query()
                ->where('agency_id', $agencyId)
                ->where('gallery_id', $galleryId)
                ->where('id', $collectionId)
                ->first();

            if ($collection === null) {
                throw new BiometricAuthorizationException('Face collection does not belong to target gallery.');
            }

            $asset = GalleryAsset::query()
                ->where('agency_id', $agencyId)
                ->where('gallery_id', $galleryId)
                ->where('id', $galleryAssetId)
                ->first();

            if ($asset === null) {
                throw new BiometricAuthorizationException('Gallery asset does not exist in target gallery.');
            }

            $existing = FaceAssetIndexState::query()
                ->where('agency_id', $agencyId)
                ->where('collection_id', $collectionId)
                ->where('gallery_asset_id', $galleryAssetId)
                ->where('asset_version', $assetVersion)
                ->first();

            if ($existing !== null) {
                if ($existing->provider_photo_id !== $providerPhotoId) {
                    throw new BiometricAuthorizationException('Provider photo identifier conflict for indexed asset version.');
                }

                $updates = [];
                if ($operationId !== null && $existing->operation_id === null) {
                    $updates['operation_id'] = $operationId;
                }
                if ($idempotencyKey !== null && $existing->idempotency_key === null) {
                    $updates['idempotency_key'] = $idempotencyKey;
                }
                if ($updates !== []) {
                    $existing->forceFill($updates)->save();
                }

                return $existing->fresh();
            }

            try {
                return DB::transaction(static fn (): FaceAssetIndexState => FaceAssetIndexState::query()->create([
                    'agency_id' => $agencyId,
                    'gallery_id' => $galleryId,
                    'collection_id' => $collectionId,
                    'gallery_asset_id' => $galleryAssetId,
                    'asset_version' => $assetVersion,
                    'provider' => (string) $collection->provider,
                    'provider_account_namespace' => (string) $collection->provider_account_namespace,
                    'index_generation' => (int) $collection->index_generation,
                    'provider_photo_id' => $providerPhotoId,
                    'operation_id' => $operationId,
                    'idempotency_key' => $idempotencyKey,
                    'status' => $status->value,
                    'faces_detected_count' => 0,
                    'indexed_face_count' => 0,
                    'rejected_face_count' => 0,
                    'attempts' => 0,
                    'claim_generation' => 0,
                ]));
            } catch (QueryException) {
                return FaceAssetIndexState::query()
                    ->where('agency_id', $agencyId)
                    ->where('collection_id', $collectionId)
                    ->where('gallery_asset_id', $galleryAssetId)
                    ->where('asset_version', $assetVersion)
                    ->firstOrFail();
            }
        });
    }

    public function claimForProcessing(
        string $agencyId,
        string $indexStateId,
        string $workerIdentifier,
        int $leaseTtlSeconds = 120,
    ): ?FaceAssetIndexState {
        return DB::transaction(function () use ($agencyId, $indexStateId, $workerIdentifier, $leaseTtlSeconds): ?FaceAssetIndexState {
            $now = now();
            $row = FaceAssetIndexState::query()
                ->where('agency_id', $agencyId)
                ->where('id', $indexStateId)
                ->lockForUpdate()
                ->first();

            if ($row === null) {
                return null;
            }

            $isExpiredProcessing = $row->status === AssetIndexStatus::Processing->value
                && $row->lease_expires_at !== null
                && CarbonImmutable::parse($row->lease_expires_at)->lessThanOrEqualTo($now);

            if ($isExpiredProcessing && is_string($row->idempotency_key) && trim($row->idempotency_key) !== '') {
                $priorUsage = FaceProviderUsageLog::query()
                    ->where('agency_id', $agencyId)
                    ->where('provider', (string) $row->provider)
                    ->where('operation_type', 'index_photo')
                    ->where('idempotency_key', (string) $row->idempotency_key)
                    ->lockForUpdate()
                    ->first();

                if ($priorUsage !== null && (
                    in_array($priorUsage->usage_state, ['confirmed', 'ambiguous'], true)
                    || in_array($priorUsage->operation_phase, [
                        'provider_dispatched',
                        'provider_success_confirmed',
                        'provider_success_persistence_failed',
                        'provider_outcome_unknown',
                    ], true)
                )) {
                    $row->forceFill([
                        'status' => AssetIndexStatus::ReconciliationRequired->value,
                        'last_error_code' => 'expired_dispatched_lease_requires_reconciliation',
                        'claim_token' => null,
                        'lease_expires_at' => null,
                    ])->save();

                    return null;
                }
            }

            $isClaimableStatus = in_array($row->status, [
                AssetIndexStatus::Pending->value,
                AssetIndexStatus::Failed->value,
            ], true) || $isExpiredProcessing;

            if (! $isClaimableStatus) {
                return null;
            }

            $expectedGen = (int) $row->claim_generation;
            $claimNonce = bin2hex(random_bytes(24));

            $updated = FaceAssetIndexState::query()
                ->where('agency_id', $agencyId)
                ->where('id', $indexStateId)
                ->where('claim_generation', $expectedGen)
                ->update([
                    'status' => AssetIndexStatus::Processing->value,
                    'claimed_by' => $workerIdentifier,
                    'claim_token' => $claimNonce,
                    'claim_generation' => $expectedGen + 1,
                    'lease_expires_at' => $now->copy()->addSeconds(max(30, $leaseTtlSeconds)),
                    'last_attempted_at' => $now,
                    'attempts' => ((int) $row->attempts) + 1,
                    'updated_at' => $now,
                ]);

            if ($updated !== 1) {
                return null;
            }

            return $row->fresh();
        });
    }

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
    ): FaceAssetIndexState {
        return DB::transaction(function () use (
            $agencyId,
            $indexStateId,
            $facesDetectedCount,
            $providerFaceIds,
            $indexedFaceCount,
            $rejectedFaceCount,
            $modelVersion,
            $expectedClaimToken,
            $expectedClaimGeneration,
        ): FaceAssetIndexState {
            $state = FaceAssetIndexState::query()
                ->where('agency_id', $agencyId)
                ->where('id', $indexStateId)
                ->lockForUpdate()
                ->first();

            if ($state === null) {
                throw new BiometricAuthorizationException('Asset index state record was not found.');
            }

            if ($expectedClaimToken !== null && $state->claim_token !== $expectedClaimToken) {
                throw new BiometricAuthorizationException('Indexing worker lease token was superseded by a newer claim.');
            }
            if ($expectedClaimGeneration !== null && (int) $state->claim_generation !== $expectedClaimGeneration) {
                throw new BiometricAuthorizationException('Indexing worker claim generation was superseded.');
            }

            $resolvedIndexed = $indexedFaceCount ?? max(0, $facesDetectedCount - max(0, $rejectedFaceCount));
            $wasIndexed = $state->status === AssetIndexStatus::Indexed->value;

            if ($resolvedIndexed > 0) {
                $newStatus = AssetIndexStatus::Indexed->value;
            } elseif ($facesDetectedCount > 0 && $rejectedFaceCount > 0) {
                $newStatus = AssetIndexStatus::RejectedQuality->value;
            } else {
                $newStatus = AssetIndexStatus::NoFaces->value;
            }

            $state->forceFill([
                'status' => $newStatus,
                'faces_detected_count' => max(0, $facesDetectedCount),
                'indexed_face_count' => max(0, $resolvedIndexed),
                'rejected_face_count' => max(0, $rejectedFaceCount),
                'model_version' => $modelVersion !== null ? substr($modelVersion, 0, 64) : $state->model_version,
                'last_error_code' => null,
                'claim_token' => null,
                'lease_expires_at' => null,
                'indexed_at' => now(),
                'reconciled_at' => $state->status === AssetIndexStatus::ReconciliationRequired->value ? now() : $state->reconciled_at,
            ])->save();

            foreach ($providerFaceIds as $index => $faceId) {
                if (trim($faceId) === '') {
                    continue;
                }

                FaceProviderReference::query()->updateOrCreate(
                    [
                        'agency_id' => $agencyId,
                        'index_state_id' => $state->id,
                        'face_index' => $index,
                    ],
                    [
                        'provider_face_id' => $faceId,
                        'status' => 'active',
                    ],
                );
            }

            if (! $wasIndexed && $newStatus === AssetIndexStatus::Indexed->value) {
                FaceCollection::query()
                    ->where('agency_id', $agencyId)
                    ->where('id', $state->collection_id)
                    ->increment('indexed_photo_count');
            }

            return $state->fresh();
        });
    }

    public function markFailure(
        string $agencyId,
        string $indexStateId,
        string $errorCode,
        bool $reconciliationRequired = false,
        ?string $expectedClaimToken = null,
        ?int $expectedClaimGeneration = null,
    ): FaceAssetIndexState {
        return DB::transaction(function () use (
            $agencyId,
            $indexStateId,
            $errorCode,
            $reconciliationRequired,
            $expectedClaimToken,
            $expectedClaimGeneration,
        ): FaceAssetIndexState {
            $state = FaceAssetIndexState::query()
                ->where('agency_id', $agencyId)
                ->where('id', $indexStateId)
                ->lockForUpdate()
                ->first();

            if ($state === null) {
                throw new BiometricAuthorizationException('Asset index state record was not found.');
            }

            if ($expectedClaimToken !== null && $state->claim_token !== $expectedClaimToken) {
                throw new BiometricAuthorizationException('Indexing worker lease token was superseded before failure transition.');
            }
            if ($expectedClaimGeneration !== null && (int) $state->claim_generation !== $expectedClaimGeneration) {
                throw new BiometricAuthorizationException('Indexing worker claim generation was superseded before failure transition.');
            }

            $state->forceFill([
                'status' => $reconciliationRequired ? AssetIndexStatus::ReconciliationRequired->value : AssetIndexStatus::Failed->value,
                'last_error_code' => substr($errorCode, 0, 64),
                'claim_token' => null,
                'lease_expires_at' => null,
            ])->save();

            return $state->fresh();
        });
    }

    public function markExcludedOrDeleted(
        string $agencyId,
        string $galleryId,
        string $galleryAssetId,
        int $assetVersion,
        AssetIndexStatus $status,
        ?string $errorCode = null,
    ): int {
        $affected = FaceAssetIndexState::query()
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $galleryId)
            ->where('gallery_asset_id', $galleryAssetId)
            ->where('asset_version', $assetVersion)
            ->update([
                'status' => $status->value,
                'last_error_code' => $errorCode !== null ? substr($errorCode, 0, 64) : null,
                'claim_token' => null,
                'lease_expires_at' => null,
                'updated_at' => now(),
            ]);

        if ($status === AssetIndexStatus::Deleted || $status === AssetIndexStatus::Excluded) {
            $stateIds = FaceAssetIndexState::query()
                ->where('agency_id', $agencyId)
                ->where('gallery_id', $galleryId)
                ->where('gallery_asset_id', $galleryAssetId)
                ->where('asset_version', $assetVersion)
                ->pluck('id');

            if ($stateIds->isNotEmpty()) {
                FaceProviderReference::query()
                    ->where('agency_id', $agencyId)
                    ->whereIn('index_state_id', $stateIds)
                    ->update(['status' => 'deleted', 'updated_at' => now()]);
            }
        }

        return $affected;
    }

    public function markVersionStale(
        string $agencyId,
        string $galleryId,
        string $galleryAssetId,
        int $priorVersion,
    ): int {
        return FaceAssetIndexState::query()
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $galleryId)
            ->where('gallery_asset_id', $galleryAssetId)
            ->where('asset_version', '<', $priorVersion)
            ->whereIn('status', ['pending', 'processing', 'indexed', 'no_faces', 'rejected_quality', 'failed', 'reconciliation_required'])
            ->update([
                'status' => AssetIndexStatus::Stale->value,
                'claim_token' => null,
                'lease_expires_at' => null,
                'updated_at' => now(),
            ]);
    }

    public function galleryStateCounts(string $agencyId, string $galleryId, int $activeIndexGeneration): array
    {
        $defaults = [
            'pending' => 0,
            'processing' => 0,
            'indexed' => 0,
            'no_faces' => 0,
            'rejected_quality' => 0,
            'failed' => 0,
            'reconciliation_required' => 0,
            'excluded' => 0,
            'deleted' => 0,
            'stale' => 0,
        ];

        $rows = DB::table('face_asset_index_states')
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $galleryId)
            ->when($activeIndexGeneration > 0, static fn ($q) => $q->where('index_generation', $activeIndexGeneration))
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->get();

        foreach ($rows as $row) {
            $key = (string) $row->status;
            if (array_key_exists($key, $defaults)) {
                $defaults[$key] = (int) $row->aggregate;
            }
        }

        return $defaults;
    }

    public function getGalleryDashboardMetrics(
        string $agencyId,
        string $galleryId,
        string $provider,
        int $activeIndexGeneration,
    ): array {
        $counts = $this->galleryStateCounts($agencyId, $galleryId, $activeIndexGeneration);

        $period = now()->format('Y-m');
        $quota = AgencyFaceQuota::query()
            ->where('agency_id', $agencyId)
            ->where('provider', $provider)
            ->where('billing_period', $period)
            ->first();

        $usageSums = DB::table('face_provider_usage_logs')
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $galleryId)
            ->where('operation_type', 'index_photo')
            ->whereIn('usage_state', ['reserved', 'confirmed', 'ambiguous'])
            ->selectRaw('COALESCE(SUM(credits_used), 0) as credits, COALESCE(SUM(estimated_micro_usd), 0) as micro_usd')
            ->first();

        return [
            'counts' => $counts,
            'usage' => [
                'estimated_credits' => $usageSums !== null ? (int) $usageSums->credits : 0,
                'estimated_micro_usd' => $usageSums !== null ? (int) $usageSums->micro_usd : 0,
                'monthly_index_used' => $quota !== null ? (int) $quota->monthly_index_used : 0,
                'monthly_index_limit' => $quota !== null ? (int) $quota->monthly_index_limit : 0,
            ],
        ];
    }

    public function isAssetIndexTerminalOrReconciling(
        string $agencyId,
        string $galleryId,
        string $galleryAssetId,
        int $assetVersion,
    ): bool {
        return FaceAssetIndexState::query()
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $galleryId)
            ->where('gallery_asset_id', $galleryAssetId)
            ->where('asset_version', $assetVersion)
            ->whereIn('status', [
                AssetIndexStatus::Indexed->value,
                AssetIndexStatus::NoFaces->value,
                AssetIndexStatus::RejectedQuality->value,
                AssetIndexStatus::ReconciliationRequired->value,
                AssetIndexStatus::Processing->value,
            ])
            ->exists();
    }

    public function listRetryableFailedAssets(string $agencyId, string $galleryId): array
    {
        return FaceAssetIndexState::query()
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $galleryId)
            ->where('status', AssetIndexStatus::Failed->value)
            ->get(['gallery_asset_id', 'asset_version'])
            ->map(static fn (FaceAssetIndexState $state): array => [
                'gallery_asset_id' => (string) $state->gallery_asset_id,
                'asset_version' => (int) $state->asset_version,
            ])
            ->values()
            ->all();
    }
}
