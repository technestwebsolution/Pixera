<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Repositories;

use App\Modules\FaceRecognition\Contracts\FaceCollectionRepository;
use App\Modules\FaceRecognition\DTOs\IndexedAssetMapping;
use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;
use App\Modules\FaceRecognition\Models\FaceAssetIndexState;
use App\Modules\FaceRecognition\Models\FaceCollection;
use App\Modules\MediaAndGalleries\Models\Gallery;
use App\Modules\MediaAndGalleries\Models\GalleryAsset;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class EloquentFaceCollectionRepository implements FaceCollectionRepository
{
    public function findActiveCollection(
        string $agencyId,
        string $galleryId,
        string $provider,
        string $providerAccountNamespace,
    ): ?FaceCollection {
        return FaceCollection::query()
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $galleryId)
            ->where('provider', $provider)
            ->where('provider_account_namespace', $providerAccountNamespace)
            ->whereIn('status', ['creating', 'active'])
            ->first();
    }

    public function createOrReuseActiveCollection(
        string $agencyId,
        string $galleryId,
        string $provider,
        string $providerAccountNamespace,
        string $externalCollectionId,
    ): FaceCollection {
        $existing = $this->findActiveCollection($agencyId, $galleryId, $provider, $providerAccountNamespace);
        if ($existing !== null) {
            return $existing;
        }

        $gallery = Gallery::query()
            ->where('agency_id', $agencyId)
            ->where('id', $galleryId)
            ->first();

        if ($gallery === null) {
            throw new BiometricAuthorizationException('Gallery does not exist in agency for face collection creation.');
        }

        $maxGeneration = (int) (FaceCollection::query()
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $galleryId)
            ->where('provider', $provider)
            ->where('provider_account_namespace', $providerAccountNamespace)
            ->max('index_generation') ?? 0);

        try {
            return FaceCollection::query()->create([
                'agency_id' => $agencyId,
                'gallery_id' => $galleryId,
                'provider' => $provider,
                'provider_account_namespace' => $providerAccountNamespace,
                'external_collection_id' => $externalCollectionId,
                'index_generation' => $maxGeneration + 1,
                'status' => 'active',
                'deletion_phase' => 'not_deleting',
                'indexed_photo_count' => 0,
            ]);
        } catch (QueryException) {
            return $this->findActiveCollection($agencyId, $galleryId, $provider, $providerAccountNamespace)
                ?? throw new BiometricAuthorizationException('Unable to create or reuse active face collection.');
        }
    }

    public function advanceGenerationAndReplace(
        string $agencyId,
        string $galleryId,
        string $provider,
        string $providerAccountNamespace,
        string $newExternalCollectionId,
    ): FaceCollection {
        return DB::transaction(function () use (
            $agencyId,
            $galleryId,
            $provider,
            $providerAccountNamespace,
            $newExternalCollectionId,
        ): FaceCollection {
            $maxGeneration = (int) (FaceCollection::query()
                ->where('agency_id', $agencyId)
                ->where('gallery_id', $galleryId)
                ->where('provider', $provider)
                ->where('provider_account_namespace', $providerAccountNamespace)
                ->max('index_generation') ?? 0);

            FaceCollection::query()
                ->where('agency_id', $agencyId)
                ->where('gallery_id', $galleryId)
                ->where('provider', $provider)
                ->where('provider_account_namespace', $providerAccountNamespace)
                ->whereIn('status', ['creating', 'active'])
                ->update([
                    'status' => 'deleting',
                    'deletion_phase' => 'deletion_pending',
                    'updated_at' => now(),
                ]);

            return FaceCollection::query()->create([
                'agency_id' => $agencyId,
                'gallery_id' => $galleryId,
                'provider' => $provider,
                'provider_account_namespace' => $providerAccountNamespace,
                'external_collection_id' => $newExternalCollectionId,
                'index_generation' => $maxGeneration + 1,
                'status' => 'active',
                'deletion_phase' => 'not_deleting',
                'indexed_photo_count' => 0,
            ]);
        });
    }

    public function resolveIndexedAssetMapping(
        string $provider,
        string $providerAccountNamespace,
        string $externalCollectionId,
        string $providerPhotoId,
    ): ?IndexedAssetMapping {
        $collection = FaceCollection::query()
            ->where('provider', $provider)
            ->where('provider_account_namespace', $providerAccountNamespace)
            ->where('external_collection_id', $externalCollectionId)
            ->where('status', 'active')
            ->first();

        if ($collection === null) {
            return null;
        }

        $state = FaceAssetIndexState::query()
            ->where('agency_id', $collection->agency_id)
            ->where('gallery_id', $collection->gallery_id)
            ->where('collection_id', $collection->id)
            ->where('index_generation', $collection->index_generation)
            ->where('provider_photo_id', $providerPhotoId)
            ->where('status', 'indexed')
            ->first();

        if ($state === null) {
            return null;
        }

        $asset = GalleryAsset::query()
            ->where('agency_id', $collection->agency_id)
            ->where('gallery_id', $collection->gallery_id)
            ->where('id', $state->gallery_asset_id)
            ->where('publication_status', 'published')
            ->first();

        if ($asset === null || (int) $asset->current_version !== (int) $state->asset_version) {
            return null;
        }

        return new IndexedAssetMapping(
            agencyId: (string) $collection->agency_id,
            galleryId: (string) $collection->gallery_id,
            provider: $provider,
            providerAccountNamespace: $providerAccountNamespace,
            collectionId: (string) $collection->id,
            indexGeneration: (int) $collection->index_generation,
            providerPhotoId: $providerPhotoId,
            assetId: (string) $asset->id,
            assetVersion: (int) $asset->current_version,
        );
    }
}
