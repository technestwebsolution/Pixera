<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Repositories;

use App\Modules\FaceRecognition\Contracts\BiometricExclusionPolicy;
use App\Modules\FaceRecognition\Contracts\FaceCollectionRepository;
use App\Modules\FaceRecognition\DTOs\IndexedAssetMapping;
use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;
use App\Modules\FaceRecognition\Models\FaceAssetIndexState;
use App\Modules\FaceRecognition\Models\FaceCollection;
use App\Modules\MediaAndGalleries\Models\AgencyStorageConnection;
use App\Modules\MediaAndGalleries\Models\Gallery;
use App\Modules\MediaAndGalleries\Models\GalleryAsset;
use App\Modules\MediaAndGalleries\Models\StorageObject;
use App\Modules\MediaAndGalleries\Support\MediaDatabase as DB;
use Illuminate\Database\QueryException;

final class EloquentFaceCollectionRepository implements FaceCollectionRepository
{
    public function __construct(
        private readonly ?BiometricExclusionPolicy $exclusionPolicy = null,
    ) {}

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
            return DB::transaction(static fn (): FaceCollection => FaceCollection::query()->create([
                'agency_id' => $agencyId,
                'gallery_id' => $galleryId,
                'provider' => $provider,
                'provider_account_namespace' => $providerAccountNamespace,
                'external_collection_id' => $externalCollectionId,
                'index_generation' => $maxGeneration + 1,
                'status' => 'active',
                'deletion_phase' => 'not_deleting',
                'indexed_photo_count' => 0,
            ]));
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
            ->where('biometric_excluded', false)
            ->first();

        if ($asset === null || (int) $asset->current_version !== (int) $state->asset_version) {
            return null;
        }

        $object = StorageObject::query()
            ->where('agency_id', $collection->agency_id)
            ->where('id', $asset->storage_object_id)
            ->where('status', 'active')
            ->first();
        if ($object === null) {
            return null;
        }

        if ($object->storage_connection_id !== null) {
            $activeConnection = AgencyStorageConnection::query()
                ->where('agency_id', $collection->agency_id)
                ->where('id', $object->storage_connection_id)
                ->where('status', 'active')
                ->exists();

            if (! $activeConnection) {
                return null;
            }
        }

        if ($this->exclusionPolicy?->isAssetExcludedFromIndexing(
            (string) $collection->agency_id,
            (string) $collection->gallery_id,
            (string) $asset->id,
            (int) $asset->current_version,
            (string) $collection->id,
        ) === true) {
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

    /**
     * Batch-resolve indexed asset mappings for multiple SightRadar photo IDs in an active collection.
     *
     * @param  list<string>  $providerPhotoIds
     * @return array<string, IndexedAssetMapping>
     */
    public function resolveIndexedAssetMappingsBatch(
        FaceCollection $collection,
        array $providerPhotoIds,
    ): array {
        if ($collection->status !== 'active' || $providerPhotoIds === []) {
            return [];
        }

        $uniquePhotoIds = array_values(array_unique(array_filter(
            array_map(static fn (string $id): string => trim($id), $providerPhotoIds),
            static fn (string $id): bool => $id !== '',
        )));

        if ($uniquePhotoIds === []) {
            return [];
        }

        $statesByPhotoId = [];
        foreach (array_chunk($uniquePhotoIds, 500) as $photoIdChunk) {
            $chunkStates = FaceAssetIndexState::query()
                ->where('agency_id', $collection->agency_id)
                ->where('gallery_id', $collection->gallery_id)
                ->where('collection_id', $collection->id)
                ->where('index_generation', $collection->index_generation)
                ->whereIn('provider_photo_id', $photoIdChunk)
                ->where('status', 'indexed')
                ->get();

            foreach ($chunkStates as $state) {
                $statesByPhotoId[(string) $state->provider_photo_id] = $state;
            }
        }

        if ($statesByPhotoId === []) {
            return [];
        }

        $assetIds = array_values(array_unique(array_map(
            static fn (FaceAssetIndexState $state): string => (string) $state->gallery_asset_id,
            $statesByPhotoId,
        )));

        $assetsById = [];
        foreach (array_chunk($assetIds, 500) as $assetIdChunk) {
            $chunkAssets = GalleryAsset::query()
                ->where('agency_id', $collection->agency_id)
                ->where('gallery_id', $collection->gallery_id)
                ->whereIn('id', $assetIdChunk)
                ->where('publication_status', 'published')
                ->where('biometric_excluded', false)
                ->get();

            foreach ($chunkAssets as $asset) {
                $assetsById[(string) $asset->id] = $asset;
            }
        }

        $matchedStates = [];
        $storageObjectIds = [];
        foreach ($statesByPhotoId as $photoId => $state) {
            $asset = $assetsById[(string) $state->gallery_asset_id] ?? null;
            if (! $asset instanceof GalleryAsset || (int) $asset->current_version !== (int) $state->asset_version) {
                continue;
            }

            $matchedStates[$photoId] = ['state' => $state, 'asset' => $asset];
            $storageObjectIds[$asset->storage_object_id] = $asset->storage_object_id;
        }

        if ($matchedStates === [] || $storageObjectIds === []) {
            return [];
        }

        $objectsById = [];
        $connectionIds = [];
        foreach (array_chunk(array_values($storageObjectIds), 500) as $objectIdChunk) {
            $chunkObjects = StorageObject::query()
                ->where('agency_id', $collection->agency_id)
                ->whereIn('id', $objectIdChunk)
                ->where('status', 'active')
                ->get();

            foreach ($chunkObjects as $object) {
                $objectsById[(string) $object->id] = $object;
                if ($object->storage_connection_id !== null) {
                    $connectionIds[(string) $object->storage_connection_id] = (string) $object->storage_connection_id;
                }
            }
        }

        $activeConnections = [];
        if ($connectionIds !== []) {
            foreach (array_chunk(array_values($connectionIds), 500) as $connectionIdChunk) {
                $activeChunk = AgencyStorageConnection::query()
                    ->where('agency_id', $collection->agency_id)
                    ->whereIn('id', $connectionIdChunk)
                    ->where('status', 'active')
                    ->pluck('id');

                foreach ($activeChunk as $connectionId) {
                    $activeConnections[(string) $connectionId] = true;
                }
            }
        }

        $candidateAssetVersions = [];
        $surviving = [];
        foreach ($matchedStates as $photoId => $entry) {
            /** @var GalleryAsset $asset */
            $asset = $entry['asset'];
            $object = $objectsById[(string) $asset->storage_object_id] ?? null;
            if (! $object instanceof StorageObject) {
                continue;
            }

            if ($object->storage_connection_id !== null && ! isset($activeConnections[(string) $object->storage_connection_id])) {
                continue;
            }

            $candidateAssetVersions[(string) $asset->id] = (int) $asset->current_version;
            $surviving[$photoId] = $asset;
        }

        if ($surviving === []) {
            return [];
        }

        $excludedMap = $this->exclusionPolicy?->filterExcludedAssetVersions(
            (string) $collection->agency_id,
            (string) $collection->gallery_id,
            $candidateAssetVersions,
            (string) $collection->id,
        ) ?? [];

        $mappings = [];
        foreach ($surviving as $photoId => $asset) {
            $exclusionKey = "{$asset->id}:{$asset->current_version}";
            if (isset($excludedMap[$exclusionKey])) {
                continue;
            }

            $mappings[$photoId] = new IndexedAssetMapping(
                agencyId: (string) $collection->agency_id,
                galleryId: (string) $collection->gallery_id,
                provider: (string) $collection->provider,
                providerAccountNamespace: (string) $collection->provider_account_namespace,
                collectionId: (string) $collection->id,
                indexGeneration: (int) $collection->index_generation,
                providerPhotoId: $photoId,
                assetId: (string) $asset->id,
                assetVersion: (int) $asset->current_version,
            );
        }

        return $mappings;
    }
}
