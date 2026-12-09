<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Repositories;

use App\Modules\FaceRecognition\Contracts\BiometricExclusionPolicy;
use App\Modules\FaceRecognition\Models\BiometricDeletionRecord;
use App\Modules\FaceRecognition\Models\FaceAssetIndexState;
use App\Modules\FaceRecognition\Models\FaceCollection;

final class EloquentBiometricExclusionPolicy implements BiometricExclusionPolicy
{
    public function isAssetExcludedFromIndexing(
        string $agencyId,
        string $galleryId,
        string $assetId,
        int $assetVersion,
        ?string $collectionId = null,
    ): bool {
        // Explicit asset-level exclusion permanently prevents unauthorized biometric re-indexing across generations.
        $explicitlyExcluded = FaceAssetIndexState::query()
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $galleryId)
            ->where('gallery_asset_id', $assetId)
            ->where('status', 'excluded')
            ->exists();

        if ($explicitlyExcluded) {
            return true;
        }

        $targetCollectionIds = $this->resolveDeletedCheckCollectionIds($agencyId, $galleryId, $collectionId);

        // Exact version-level deletion prevents re-indexing/matching the erased version within the target
        // active collection without letting retired collections hide newly authorized collection replacements.
        $deletedQuery = FaceAssetIndexState::query()
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $galleryId)
            ->where('gallery_asset_id', $assetId)
            ->where('asset_version', $assetVersion)
            ->where('status', 'deleted');

        if ($targetCollectionIds !== []) {
            $deletedQuery->whereIn('collection_id', $targetCollectionIds);
        }

        if ($deletedQuery->exists()) {
            return true;
        }

        // Distinguish compliance collection erasure from normal collection replacement:
        // replacement creates a higher-generation active collection without a blocking erasure record.
        $erasure = BiometricDeletionRecord::query()
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $galleryId)
            ->where('scope', 'collection_erasure')
            ->latest('requested_at')
            ->first();

        if ($erasure === null) {
            return false;
        }

        $fencedGen = (int) ($erasure->fenced_index_generation ?? 0);

        $newerActiveCollection = FaceCollection::query()
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $galleryId)
            ->where('status', 'active')
            ->where('index_generation', '>', $fencedGen)
            ->exists();

        return ! $newerActiveCollection;
    }

    /**
     * Batch-evaluate exclusions across candidate asset IDs in constant query count.
     *
     * @param  array<string, int>  $assetVersionsByAssetId
     * @return array<string, true>
     */
    public function filterExcludedAssetVersions(
        string $agencyId,
        string $galleryId,
        array $assetVersionsByAssetId,
        ?string $collectionId = null,
    ): array {
        if ($assetVersionsByAssetId === []) {
            return [];
        }

        $erasure = BiometricDeletionRecord::query()
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $galleryId)
            ->where('scope', 'collection_erasure')
            ->latest('requested_at')
            ->first();

        if ($erasure !== null) {
            $fencedGen = (int) ($erasure->fenced_index_generation ?? 0);

            $newerActiveCollection = FaceCollection::query()
                ->where('agency_id', $agencyId)
                ->where('gallery_id', $galleryId)
                ->where('status', 'active')
                ->where('index_generation', '>', $fencedGen)
                ->exists();

            if (! $newerActiveCollection) {
                $allExcluded = [];
                foreach ($assetVersionsByAssetId as $assetId => $assetVersion) {
                    $allExcluded["{$assetId}:{$assetVersion}"] = true;
                }

                return $allExcluded;
            }
        }

        $targetCollectionIds = array_flip($this->resolveDeletedCheckCollectionIds($agencyId, $galleryId, $collectionId));
        $excluded = [];
        $assetIds = array_map('strval', array_keys($assetVersionsByAssetId));

        foreach (array_chunk($assetIds, 500) as $assetIdChunk) {
            $rows = FaceAssetIndexState::query()
                ->where('agency_id', $agencyId)
                ->where('gallery_id', $galleryId)
                ->whereIn('gallery_asset_id', $assetIdChunk)
                ->whereIn('status', ['excluded', 'deleted'])
                ->get(['collection_id', 'gallery_asset_id', 'asset_version', 'status']);

            foreach ($rows as $row) {
                $assetId = (string) $row->gallery_asset_id;
                $requestedVersion = $assetVersionsByAssetId[$assetId] ?? null;
                if ($requestedVersion === null) {
                    continue;
                }

                if ($row->status === 'excluded') {
                    $excluded["{$assetId}:{$requestedVersion}"] = true;
                } elseif ($row->status === 'deleted' && (int) $row->asset_version === $requestedVersion) {
                    if ($targetCollectionIds === [] || isset($targetCollectionIds[(string) $row->collection_id])) {
                        $excluded["{$assetId}:{$requestedVersion}"] = true;
                    }
                }
            }
        }

        return $excluded;
    }

    /**
     * Resolve the collection IDs whose deleted index states are currently authoritative.
     *
     * @return list<string>
     */
    private function resolveDeletedCheckCollectionIds(string $agencyId, string $galleryId, ?string $collectionId): array
    {
        if ($collectionId !== null && trim($collectionId) !== '') {
            return [trim($collectionId)];
        }

        return FaceCollection::query()
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $galleryId)
            ->whereIn('status', ['creating', 'active'])
            ->pluck('id')
            ->map(static fn ($id): string => (string) $id)
            ->all();
    }
}
