<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Http\Controllers;

use App\Modules\IdentityAndOrganizations\Contracts\AgencyWorkspace;
use App\Modules\IdentityAndOrganizations\Services\RequestMemberContext;
use App\Modules\MediaAndGalleries\Contracts\MediaStorageProvider;
use App\Modules\MediaAndGalleries\Exceptions\MediaAccessException;
use App\Modules\MediaAndGalleries\Exceptions\MediaStorageAuthorizationException;
use App\Modules\MediaAndGalleries\Exceptions\MediaStorageProviderException;
use App\Modules\MediaAndGalleries\Jobs\SyncDriveChangesJob;
use App\Modules\MediaAndGalleries\Jobs\SyncLinkedFolderInventoryJob;
use App\Modules\MediaAndGalleries\Models\AgencyStorageConnection;
use App\Modules\MediaAndGalleries\Models\AssetVariant;
use App\Modules\MediaAndGalleries\Models\Gallery;
use App\Modules\MediaAndGalleries\Models\GalleryAsset;
use App\Modules\MediaAndGalleries\Models\StorageLinkedFolder;
use App\Modules\MediaAndGalleries\Models\StorageSyncCursor;
use App\Modules\MediaAndGalleries\Models\StorageSyncWorkIntent;
use App\Modules\MediaAndGalleries\Repositories\EloquentStorageConnectionRepository;
use App\Modules\MediaAndGalleries\Services\PrivateMediaDeliveryService;
use App\Modules\MediaAndGalleries\Services\ThumbnailCacheManager;
use App\Modules\MediaAndGalleries\Support\QueueRouting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class GoogleDriveSyncController
{
    public function status(
        Request $request,
        string $gallery,
        RequestMemberContext $contexts,
        ThumbnailCacheManager $cacheManager,
        MediaStorageProvider $provider,
    ): JsonResponse {
        if (config('media.google_drive.enabled') !== true) {
            return response()->json([
                'data' => [
                    'integration_enabled' => false,
                    'sync_enabled' => false,
                    'status' => 'disabled',
                ],
            ]);
        }

        $actor = $contexts->current($request);
        if ($actor === null) {
            return response()->json(['message' => 'Agency context is required.'], 409);
        }

        $agencyId = $actor->agencyReference;
        $galleryModel = Gallery::query()
            ->where('agency_id', $agencyId)
            ->where('id', $gallery)
            ->first();

        if ($galleryModel === null) {
            return response()->json(['message' => 'Gallery was not found.'], 404);
        }
        if ((bool) ($galleryModel->is_locked ?? false) && ! app(AgencyWorkspace::class)->isAdministrator($actor)) {
            return response()->json(['message' => 'This gallery is locked. Only an agency administrator can access it.'], 403);
        }

        $activeConn = AgencyStorageConnection::query()
            ->where('agency_id', $agencyId)
            ->where('provider', 'google_drive')
            ->where('status', 'active')
            ->first();

        $latestConn = $activeConn ?? AgencyStorageConnection::query()
            ->where('agency_id', $agencyId)
            ->where('provider', 'google_drive')
            ->latest('updated_at')
            ->first();

        $linkedFolder = $galleryModel->linked_folder_id !== null
            ? StorageLinkedFolder::query()
                ->where('agency_id', $agencyId)
                ->where('id', $galleryModel->linked_folder_id)
                ->first()
            : null;

        $assetIds = GalleryAsset::query()
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $galleryModel->id)
            ->pluck('storage_object_id');

        $totalAssets = $assetIds->count();
        $readyThumbnails = $assetIds->isNotEmpty()
            ? AssetVariant::query()
                ->where('agency_id', $agencyId)
                ->whereIn('storage_object_id', $assetIds)
                ->where('variant', 'thumb_sm')
                ->where('status', 'ready')
                ->count()
            : 0;

        $pendingThumbnails = $linkedFolder !== null
            ? StorageSyncWorkIntent::query()
                ->where('agency_id', $agencyId)
                ->where('linked_folder_id', $linkedFolder->id)
                ->where('intent_type', 'generate_thumbnail')
                ->whereIn('status', ['pending', 'claimed'])
                ->count()
            : 0;

        $failedThumbnails = $linkedFolder !== null
            ? StorageSyncWorkIntent::query()
                ->where('agency_id', $agencyId)
                ->where('linked_folder_id', $linkedFolder->id)
                ->where('intent_type', 'generate_thumbnail')
                ->where('status', 'failed')
                ->count()
            : 0;

        $activeSyncPending = $linkedFolder !== null
            ? StorageSyncWorkIntent::query()
                ->where('agency_id', $agencyId)
                ->where('storage_connection_id', $linkedFolder->storage_connection_id)
                ->whereIn('intent_type', ['drive_initial_inventory', 'drive_full_recovery', 'drive_sync_changes'])
                ->whereIn('status', ['pending', 'claimed'])
                ->exists()
            : false;

        $preparedFaceIntents = StorageSyncWorkIntent::query()
            ->where('agency_id', $agencyId)
            ->whereIn('intent_type', ['face_index_prepare', 'face_index_remove'])
            ->where('target_id', '!=', null)
            ->where('status', 'pending')
            ->count();

        $reauthRequired = $activeConn === null
            || ($linkedFolder !== null && $linkedFolder->storage_connection_id !== $activeConn->id)
            || ($linkedFolder !== null && $linkedFolder->sync_phase === 'reauth_required');

        $syncRunning = $activeSyncPending
            || ($linkedFolder !== null && in_array($linkedFolder->sync_phase, ['inventory_pending', 'inventory_running', 'syncing'], true));

        $writable = null;
        if ($request->boolean('verify_upload') && $linkedFolder !== null) {
            $writable = false;
            if (! $reauthRequired && ! in_array($galleryModel->status, ['archived', 'deleted'], true)) {
                try {
                    $metadata = $provider->getFileMetadata($agencyId, $linkedFolder->storage_connection_id, $linkedFolder->external_folder_id);
                    $writable = $metadata->isFolder && ! $metadata->isTrashed && $metadata->canAddChildren
                        && $metadata->externalFileId === $linkedFolder->external_folder_id;
                } catch (MediaAccessException|MediaStorageAuthorizationException|MediaStorageProviderException) {
                    // Keep uploads unavailable until Drive confirms write access.
                }
            }
        }
        $canResumeImport = ! $reauthRequired && $linkedFolder !== null && StorageSyncCursor::query()
            ->where('agency_id', $agencyId)->where('storage_connection_id', $linkedFolder->storage_connection_id)
            ->where('linked_folder_id', $linkedFolder->id)->where('cursor_scope', 'folder_listing')
            ->where('connection_generation', $activeConn->lifecycle_generation)->whereNotNull('cursor_value')->exists();

        return response()->json([
            'data' => [
                'integration_enabled' => true,
                'sync_enabled' => config('media.google_drive.sync_enabled') === true,
                'connection_status' => $latestConn !== null ? $latestConn->status : 'disconnected',
                'reconnection_required' => $reauthRequired,
                'account_email' => $latestConn?->external_account_email,
                'connection_generation' => $activeConn?->lifecycle_generation,
                'gallery_generation' => (int) $galleryModel->lifecycle_generation,
                'manual_import_pending' => $canResumeImport,
                'linked_folder' => $linkedFolder !== null ? [
                    'id' => $linkedFolder->id,
                    'external_folder_id' => $linkedFolder->external_folder_id,
                    'folder_name' => $linkedFolder->folder_name,
                    'sync_status' => $linkedFolder->sync_status,
                    'sync_phase' => $linkedFolder->sync_phase,
                    'last_synced_at' => $linkedFolder->last_synced_at?->toIso8601String(),
                    'last_error_code' => $linkedFolder->last_error_code,
                    'last_error_message' => $linkedFolder->last_error_message,
                    'writable' => $writable,
                ] : null,
                'sync_running' => $syncRunning,
                'counts' => [
                    'discovered' => $linkedFolder !== null ? (int) $linkedFolder->discovered_count : 0,
                    'registered' => $linkedFolder !== null ? (int) $linkedFolder->registered_count : 0,
                    'updated' => $linkedFolder !== null ? (int) $linkedFolder->updated_count : 0,
                    'unavailable' => $linkedFolder !== null ? (int) $linkedFolder->unavailable_count : 0,
                    'failed' => ($linkedFolder !== null ? (int) $linkedFolder->failed_count : 0) + $failedThumbnails,
                ],
                'thumbnails' => [
                    'total_assets' => $totalAssets,
                    'ready' => $readyThumbnails,
                    'pending' => $pendingThumbnails,
                    'failed' => $failedThumbnails,
                    'agency_cache_bytes' => $cacheManager->readyBytesForAgency($agencyId),
                ],
                'face_indexing' => [
                    'active' => false,
                    'prepared_intents' => $preparedFaceIntents,
                ],
            ],
        ]);
    }

    public function agencyStatus(
        Request $request,
        RequestMemberContext $contexts,
        ThumbnailCacheManager $cacheManager,
    ): JsonResponse {
        if (config('media.google_drive.enabled') !== true) {
            return response()->json([
                'data' => [
                    'integration_enabled' => false,
                    'sync_enabled' => false,
                    'status' => 'disabled',
                ],
            ]);
        }

        $actor = $contexts->current($request);
        if ($actor === null) {
            return response()->json(['message' => 'Agency context is required.'], 409);
        }

        $agencyId = $actor->agencyReference;
        $activeConn = AgencyStorageConnection::query()
            ->where('agency_id', $agencyId)
            ->where('provider', 'google_drive')
            ->where('status', 'active')
            ->first();

        $latestConn = $activeConn ?? AgencyStorageConnection::query()
            ->where('agency_id', $agencyId)
            ->where('provider', 'google_drive')
            ->latest('updated_at')
            ->first();

        $folders = StorageLinkedFolder::query()
            ->where('agency_id', $agencyId)
            ->orderByDesc('updated_at')
            ->get();

        $primaryFolder = $activeConn !== null
            ? ($folders->firstWhere('storage_connection_id', $activeConn->id) ?? $folders->first())
            : $folders->first();

        $assetObjectIds = GalleryAsset::query()
            ->where('agency_id', $agencyId)
            ->pluck('storage_object_id')
            ->unique();

        $totalAssets = $assetObjectIds->count();
        $readyThumbnails = $assetObjectIds->isNotEmpty()
            ? AssetVariant::query()
                ->where('agency_id', $agencyId)
                ->whereIn('storage_object_id', $assetObjectIds)
                ->where('variant', 'thumb_sm')
                ->where('status', 'ready')
                ->count()
            : 0;

        $pendingThumbnails = StorageSyncWorkIntent::query()
            ->where('agency_id', $agencyId)
            ->where('intent_type', 'generate_thumbnail')
            ->whereIn('status', ['pending', 'claimed'])
            ->count();

        $failedThumbnails = StorageSyncWorkIntent::query()
            ->where('agency_id', $agencyId)
            ->where('intent_type', 'generate_thumbnail')
            ->where('status', 'failed')
            ->count();

        $activeSyncPending = StorageSyncWorkIntent::query()
            ->where('agency_id', $agencyId)
            ->whereIn('intent_type', ['drive_initial_inventory', 'drive_full_recovery', 'drive_sync_changes'])
            ->whereIn('status', ['pending', 'claimed'])
            ->exists();

        $preparedFaceIntents = StorageSyncWorkIntent::query()
            ->where('agency_id', $agencyId)
            ->whereIn('intent_type', ['face_index_prepare', 'face_index_remove'])
            ->where('status', 'pending')
            ->count();

        $reauthRequired = $activeConn === null
            || $folders->contains(static fn (StorageLinkedFolder $f): bool => $f->sync_status === 'active' && ($f->sync_phase === 'reauth_required' || $f->storage_connection_id !== $activeConn->id));

        $syncRunning = $activeSyncPending
            || $folders->contains(static fn (StorageLinkedFolder $f): bool => in_array($f->sync_phase, ['inventory_pending', 'inventory_running', 'syncing'], true));

        $primaryGalleryId = $primaryFolder !== null
            ? (string) (Gallery::query()
                ->where('agency_id', $agencyId)
                ->where('linked_folder_id', $primaryFolder->id)
                ->value('id') ?? '')
            : '';

        return response()->json([
            'data' => [
                'integration_enabled' => true,
                'sync_enabled' => config('media.google_drive.sync_enabled') === true,
                'connection_status' => $latestConn !== null ? $latestConn->status : 'disconnected',
                'reconnection_required' => $reauthRequired,
                'account_email' => $latestConn?->external_account_email,
                'primary_gallery_id' => $primaryGalleryId !== '' ? $primaryGalleryId : null,
                'linked_folder' => $primaryFolder !== null ? [
                    'id' => $primaryFolder->id,
                    'external_folder_id' => $primaryFolder->external_folder_id,
                    'folder_name' => $primaryFolder->folder_name,
                    'sync_status' => $primaryFolder->sync_status,
                    'sync_phase' => $primaryFolder->sync_phase,
                    'last_synced_at' => $primaryFolder->last_synced_at?->toIso8601String(),
                    'last_error_code' => $primaryFolder->last_error_code,
                    'last_error_message' => $primaryFolder->last_error_message,
                ] : null,
                'sync_running' => $syncRunning,
                'counts' => [
                    'discovered' => (int) $folders->sum('discovered_count'),
                    'registered' => (int) $folders->sum('registered_count'),
                    'updated' => (int) $folders->sum('updated_count'),
                    'unavailable' => (int) $folders->sum('unavailable_count'),
                    'failed' => ((int) $folders->sum('failed_count')) + $failedThumbnails,
                ],
                'thumbnails' => [
                    'total_assets' => $totalAssets,
                    'ready' => $readyThumbnails,
                    'pending' => $pendingThumbnails,
                    'failed' => $failedThumbnails,
                    'agency_cache_bytes' => $cacheManager->readyBytesForAgency($agencyId),
                ],
                'face_indexing' => [
                    'active' => false,
                    'prepared_intents' => $preparedFaceIntents,
                ],
            ],
        ]);
    }

    public function trigger(
        Request $request,
        string $gallery,
        RequestMemberContext $contexts,
        EloquentStorageConnectionRepository $connections,
    ): JsonResponse {
        if (config('media.google_drive.enabled') !== true || config('media.google_drive.sync_enabled') !== true) {
            return response()->json(['message' => 'Google Drive automatic synchronization is currently disabled.'], 503);
        }

        $actor = $contexts->current($request);
        if ($actor === null) {
            return response()->json(['message' => 'Agency context is required.'], 409);
        }

        $agencyId = $actor->agencyReference;
        $connection = $connections->findActiveForAgency($agencyId);
        if ($connection === null) {
            return response()->json(['message' => 'An active Google Drive connection is required before syncing.', 'code' => 'connection_inactive'], 403);
        }

        $galleryModel = Gallery::query()
            ->where('agency_id', $agencyId)
            ->where('id', $gallery)
            ->first();

        if ($galleryModel === null || $galleryModel->linked_folder_id === null || in_array($galleryModel->status, ['archived', 'deleted'], true)) {
            return response()->json(['message' => 'Gallery must be linked to an authorized Google Drive folder before syncing.'], 422);
        }
        if ((bool) ($galleryModel->is_locked ?? false) && ! app(AgencyWorkspace::class)->isAdministrator($actor)) {
            return response()->json(['message' => 'This gallery is locked. Only an agency administrator can access it.'], 403);
        }

        $linkedFolder = StorageLinkedFolder::query()
            ->where('agency_id', $agencyId)
            ->where('storage_connection_id', $connection->id)
            ->where('id', $galleryModel->linked_folder_id)
            ->first();

        if ($linkedFolder === null) {
            return response()->json(['message' => 'Linked Google Drive folder could not be resolved for the active connection.'], 422);
        }

        $validated = $request->validate([
            'force_full_inventory' => ['nullable', 'boolean'],
        ]);
        $forceFull = (bool) ($validated['force_full_inventory'] ?? false);
        $needsInventory = $forceFull || $linkedFolder->inventory_completed_at === null || $linkedFolder->inventory_next_page_token !== null;

        if ($needsInventory) {
            $linkedFolder->forceFill([
                'sync_phase' => 'inventory_pending',
                'sync_started_at' => now(),
                'last_error_code' => null,
                'last_error_message' => null,
            ])->save();

            $intentType = $forceFull ? 'drive_full_recovery' : 'drive_initial_inventory';
            $intent = $connections->enqueueDetailedWorkIntent(
                agencyId: $agencyId,
                storageConnectionId: (string) $connection->id,
                intentType: $intentType,
                dedupeKey: ($forceFull ? 'recovery:' : 'inventory:').$linkedFolder->id.':g'.$connection->lifecycle_generation,
                linkedFolderId: (string) $linkedFolder->id,
                connectionGeneration: (int) $connection->lifecycle_generation,
                payload: ['trigger' => 'manual', 'gallery_id' => $galleryModel->id],
            );

            SyncLinkedFolderInventoryJob::dispatch(
                $agencyId,
                (string) $connection->id,
                (string) $linkedFolder->id,
                (string) $intent->id,
                $forceFull,
            )->onConnection(QueueRouting::connectionFor('drive_sync'))
                ->onQueue(QueueRouting::queueName('drive_sync'));
        } else {
            $linkedFolder->forceFill(['sync_phase' => 'syncing'])->save();

            $intent = $connections->enqueueDetailedWorkIntent(
                agencyId: $agencyId,
                storageConnectionId: (string) $connection->id,
                intentType: 'drive_sync_changes',
                dedupeKey: 'changes:pending',
                linkedFolderId: (string) $linkedFolder->id,
                connectionGeneration: (int) $connection->lifecycle_generation,
                payload: ['trigger' => 'manual', 'gallery_id' => $galleryModel->id],
            );

            SyncDriveChangesJob::dispatch(
                $agencyId,
                (string) $connection->id,
                (string) $intent->id,
            )->onConnection(QueueRouting::connectionFor('drive_sync'))
                ->onQueue(QueueRouting::queueName('drive_sync'));
        }

        return response()->json([
            'data' => [
                'queued' => true,
                'work_intent_id' => (string) $intent->id,
                'mode' => $needsInventory ? ($forceFull ? 'full_recovery' : 'initial_inventory') : 'incremental_changes',
            ],
        ], 202);
    }

    public function studioThumbnail(
        Request $request,
        string $gallery,
        string $asset,
        RequestMemberContext $contexts,
        PrivateMediaDeliveryService $delivery,
    ): JsonResponse|BinaryFileResponse {
        if (config('media.google_drive.enabled') !== true) {
            return response()->json(['message' => 'Google Drive integration is currently disabled.'], 503);
        }

        $actor = $contexts->current($request);
        if ($actor === null) {
            return response()->json(['message' => 'Agency context is required.'], 409);
        }

        $validated = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'variant' => ['nullable', 'string', 'in:thumb_sm,thumb_md,preview'],
        ]);

        $galleryModel = Gallery::query()->where('agency_id', $actor->agencyReference)->where('id', $gallery)->first();
        if ($galleryModel !== null && (bool) ($galleryModel->is_locked ?? false) && ! app(AgencyWorkspace::class)->isAdministrator($actor)) {
            return response()->json(['message' => 'This gallery is locked. Only an agency administrator can access it.'], 403);
        }

        try {
            $handle = $delivery->openStudioAuthorizedThumbnail(
                agencyId: $actor->agencyReference,
                galleryId: $gallery,
                assetId: $asset,
                expectedVersion: (int) $validated['version'],
                variantName: (string) ($validated['variant'] ?? 'thumb_sm'),
            );

            $response = response()->file($handle->localPath, [
                'Content-Type' => $handle->mimeType,
                'X-Content-Type-Options' => 'nosniff',
            ]);
            $response->setPrivate();
            $response->headers->set('Cache-Control', 'private, no-store, max-age=0');

            return $response;
        } catch (MediaAccessException|MediaStorageAuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }
    }
}
