<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Repositories;

use App\Modules\FaceRecognition\Contracts\FaceIndexingRepository;
use App\Modules\FaceRecognition\Enums\AssetIndexStatus;
use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;
use App\Modules\FaceRecognition\Models\FaceAssetIndexState;
use App\Modules\FaceRecognition\Models\FaceCollection;
use App\Modules\FaceRecognition\Models\FaceProviderReference;
use App\Modules\MediaAndGalleries\Models\GalleryAsset;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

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
    ): FaceAssetIndexState {
        return DB::transaction(function () use (
            $agencyId,
            $galleryId,
            $collectionId,
            $galleryAssetId,
            $assetVersion,
            $providerPhotoId,
            $status,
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

                return $existing;
            }

            try {
                return FaceAssetIndexState::query()->create([
                    'agency_id' => $agencyId,
                    'gallery_id' => $galleryId,
                    'collection_id' => $collectionId,
                    'gallery_asset_id' => $galleryAssetId,
                    'asset_version' => $assetVersion,
                    'provider' => (string) $collection->provider,
                    'provider_account_namespace' => (string) $collection->provider_account_namespace,
                    'index_generation' => (int) $collection->index_generation,
                    'provider_photo_id' => $providerPhotoId,
                    'status' => $status->value,
                    'faces_detected_count' => 0,
                ]);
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

    public function markIndexed(
        string $agencyId,
        string $indexStateId,
        int $facesDetectedCount,
        array $providerFaceIds = [],
    ): FaceAssetIndexState {
        return DB::transaction(function () use ($agencyId, $indexStateId, $facesDetectedCount, $providerFaceIds): FaceAssetIndexState {
            $state = FaceAssetIndexState::query()
                ->where('agency_id', $agencyId)
                ->where('id', $indexStateId)
                ->first();

            if ($state === null) {
                throw new BiometricAuthorizationException('Asset index state record was not found.');
            }

            $wasIndexed = $state->status === AssetIndexStatus::Indexed->value;
            $newStatus = $facesDetectedCount > 0 ? AssetIndexStatus::Indexed->value : AssetIndexStatus::NoFaces->value;

            $state->forceFill([
                'status' => $newStatus,
                'faces_detected_count' => $facesDetectedCount,
                'last_error_code' => null,
                'indexed_at' => now(),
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
            ->whereIn('status', ['pending', 'processing', 'indexed', 'no_faces'])
            ->update([
                'status' => AssetIndexStatus::Stale->value,
                'updated_at' => now(),
            ]);
    }
}
