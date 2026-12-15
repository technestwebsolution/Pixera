<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Services;

use App\Modules\FaceRecognition\Contracts\BiometricExclusionPolicy;
use App\Modules\FaceRecognition\Services\BiometricApprovalPolicy;
use App\Modules\MediaAndGalleries\Jobs\ProcessFaceIndexIntentJob;
use App\Modules\MediaAndGalleries\Jobs\ProcessFaceRemovalIntentJob;
use App\Modules\MediaAndGalleries\Models\Gallery;
use App\Modules\MediaAndGalleries\Models\GalleryAsset;
use App\Modules\MediaAndGalleries\Models\StorageSyncWorkIntent;
use App\Modules\MediaAndGalleries\Repositories\EloquentStorageConnectionRepository;
use App\Modules\MediaAndGalleries\Support\MediaDatabase as DB;
use App\Modules\MediaAndGalleries\Support\QueueRouting;

/**
 * Prepares durable Phase F face-indexing intents without executing SightRadar calls
 * or dispatching billable recognition jobs, querying M06 strictly via BiometricExclusionPolicy.
 */
final class FaceIndexingIntentPreparer
{
    public function __construct(
        private readonly EloquentStorageConnectionRepository $connections,
        private readonly ?BiometricExclusionPolicy $exclusionPolicy = null,
    ) {}

    public function prepareForAsset(
        string $agencyId,
        Gallery $gallery,
        GalleryAsset $asset,
        int $connectionGeneration,
        string $reason = 'asset_registered',
        ?int $obsoleteVersionToRemove = null,
    ): ?StorageSyncWorkIntent {
        $connectionId = $gallery->storage_connection_id;
        if ($connectionId === null) {
            return null;
        }

        if ($obsoleteVersionToRemove !== null && $obsoleteVersionToRemove > 0 && $obsoleteVersionToRemove < (int) $asset->current_version) {
            $this->prepareVersionRemoval(
                agencyId: $agencyId,
                gallery: $gallery,
                assetId: (string) $asset->id,
                obsoleteVersion: $obsoleteVersionToRemove,
                connectionGeneration: $connectionGeneration,
                reason: 'obsolete_version_superseded',
            );
        }

        if ($asset->publication_status !== 'published') {
            return null;
        }

        if ($this->isBiometricallyExcluded($agencyId, $gallery, $asset)) {
            return null;
        }

        $operationId = $this->operationIdentity(
            agencyId: $agencyId,
            galleryId: (string) $gallery->id,
            assetId: (string) $asset->id,
            assetVersion: (int) $asset->current_version,
            connectionGeneration: $connectionGeneration,
            galleryGeneration: (int) $gallery->lifecycle_generation,
            action: 'index',
        );
        $runtimeEnabled = config('face_recognition.enabled') === true;
        $dispatchAuthorized = $runtimeEnabled && $gallery->face_recognition_enabled
            && $gallery->biometric_indexing_authorized
            && ! $gallery->face_indexing_paused
            && app(BiometricApprovalPolicy::class)->canDispatchForGallery($agencyId, (string) $gallery->id);

        $intent = $this->connections->enqueueDetailedWorkIntent(
            agencyId: $agencyId,
            storageConnectionId: $connectionId,
            intentType: 'face_index_prepare',
            dedupeKey: 'face-index:'.$asset->id.':v'.$asset->current_version.':g'.$gallery->lifecycle_generation,
            linkedFolderId: $gallery->linked_folder_id,
            targetId: (string) $asset->id,
            assetVersion: (int) $asset->current_version,
            connectionGeneration: $connectionGeneration,
            galleryLifecycleGeneration: (int) $gallery->lifecycle_generation,
            payload: [
                'agency_id' => $agencyId,
                'gallery_id' => (string) $gallery->id,
                'asset_id' => (string) $asset->id,
                'asset_version' => (int) $asset->current_version,
                'connection_generation' => $connectionGeneration,
                'gallery_lifecycle_generation' => (int) $gallery->lifecycle_generation,
                'operation_id' => $operationId,
                'reason' => $reason,
                'requires_index_request' => ! $dispatchAuthorized,
            ],
        );

        $requiresRequest = ($intent->payload['requires_index_request'] ?? false) === true;
        if ($requiresRequest && $dispatchAuthorized && $reason === 'manual_indexing_request' && $intent->status === 'pending') {
            $intent->forceFill(['payload' => array_replace($intent->payload ?? [], ['requires_index_request' => false, 'reason' => $reason])])->save();
            $requiresRequest = false;
        }

        if ($dispatchAuthorized && ! $requiresRequest) {
            $intentId = (string) $intent->id;
            DB::afterCommit(static function () use ($agencyId, $intentId): void {
                ProcessFaceIndexIntentJob::dispatch($agencyId, $intentId)
                    ->onConnection(QueueRouting::connectionFor('face_index'))
                    ->onQueue(QueueRouting::queueName('face_index'));
            });
        }

        return $intent;
    }

    public function prepareRemovalForAsset(
        string $agencyId,
        Gallery $gallery,
        GalleryAsset $asset,
        int $connectionGeneration,
        string $reason,
    ): ?StorageSyncWorkIntent {
        return $this->prepareVersionRemoval(
            agencyId: $agencyId,
            gallery: $gallery,
            assetId: (string) $asset->id,
            obsoleteVersion: (int) $asset->current_version,
            connectionGeneration: $connectionGeneration,
            reason: $reason,
        );
    }

    public function prepareVersionRemoval(
        string $agencyId,
        Gallery $gallery,
        string $assetId,
        int $obsoleteVersion,
        int $connectionGeneration,
        string $reason,
    ): ?StorageSyncWorkIntent {
        $connectionId = $gallery->storage_connection_id;
        if ($connectionId === null) {
            return null;
        }

        $operationId = $this->operationIdentity(
            agencyId: $agencyId,
            galleryId: (string) $gallery->id,
            assetId: $assetId,
            assetVersion: $obsoleteVersion,
            connectionGeneration: $connectionGeneration,
            galleryGeneration: (int) $gallery->lifecycle_generation,
            action: 'remove',
        );

        $intent = $this->connections->enqueueDetailedWorkIntent(
            agencyId: $agencyId,
            storageConnectionId: $connectionId,
            intentType: 'face_index_remove',
            dedupeKey: 'face-remove:'.$assetId.':v'.$obsoleteVersion.':g'.$gallery->lifecycle_generation,
            linkedFolderId: $gallery->linked_folder_id,
            targetId: $assetId,
            assetVersion: $obsoleteVersion,
            connectionGeneration: $connectionGeneration,
            galleryLifecycleGeneration: (int) $gallery->lifecycle_generation,
            payload: [
                'agency_id' => $agencyId,
                'gallery_id' => (string) $gallery->id,
                'asset_id' => $assetId,
                'asset_version' => $obsoleteVersion,
                'connection_generation' => $connectionGeneration,
                'gallery_lifecycle_generation' => (int) $gallery->lifecycle_generation,
                'operation_id' => $operationId,
                'reason' => $reason,
            ],
        );

        if (config('face_recognition.enabled') === true) {
            $intentId = (string) $intent->id;
            DB::afterCommit(static function () use ($agencyId, $intentId): void {
                ProcessFaceRemovalIntentJob::dispatch($agencyId, $intentId)
                    ->onConnection(QueueRouting::connectionFor('face_index'))
                    ->onQueue(QueueRouting::queueName('face_index'));
            });
        }

        return $intent;
    }

    public function isBiometricallyExcluded(string $agencyId, Gallery $gallery, GalleryAsset $asset): bool
    {
        if ((bool) $asset->biometric_excluded) {
            return true;
        }

        $policy = $this->exclusionPolicy ?? (app()->bound(BiometricExclusionPolicy::class) ? app(BiometricExclusionPolicy::class) : null);
        if ($policy === null) {
            return false;
        }

        return $policy->isAssetExcludedFromIndexing(
            agencyId: $agencyId,
            galleryId: (string) $gallery->id,
            assetId: (string) $asset->id,
            assetVersion: (int) $asset->current_version,
        );
    }

    private function operationIdentity(
        string $agencyId,
        string $galleryId,
        string $assetId,
        int $assetVersion,
        int $connectionGeneration,
        int $galleryGeneration,
        string $action,
    ): string {
        return hash('sha256', implode('|', [
            $action,
            $agencyId,
            $galleryId,
            $assetId,
            'v'.$assetVersion,
            'cg'.$connectionGeneration,
            'gg'.$galleryGeneration,
        ]));
    }
}
