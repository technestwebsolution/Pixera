<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Services\GoogleDrive;

use App\Modules\MediaAndGalleries\Contracts\AssetRegistrationRepository;
use App\Modules\MediaAndGalleries\Contracts\MediaStorageProvider;
use App\Modules\MediaAndGalleries\DTOs\StorageChangeBatch;
use App\Modules\MediaAndGalleries\DTOs\StorageItemDescriptor;
use App\Modules\MediaAndGalleries\Exceptions\MediaAccessException;
use App\Modules\MediaAndGalleries\Exceptions\MediaStorageAuthorizationException;
use App\Modules\MediaAndGalleries\Exceptions\MediaStorageProviderException;
use App\Modules\MediaAndGalleries\Jobs\GenerateAssetThumbnailsJob;
use App\Modules\MediaAndGalleries\Jobs\SyncLinkedFolderInventoryJob;
use App\Modules\MediaAndGalleries\Models\AgencyStorageConnection;
use App\Modules\MediaAndGalleries\Models\Gallery;
use App\Modules\MediaAndGalleries\Models\GalleryAsset;
use App\Modules\MediaAndGalleries\Models\StorageLinkedFolder;
use App\Modules\MediaAndGalleries\Models\StorageObject;
use App\Modules\MediaAndGalleries\Models\StorageSyncCursor;
use App\Modules\MediaAndGalleries\Repositories\EloquentStorageConnectionRepository;
use App\Modules\MediaAndGalleries\Services\FaceIndexingIntentPreparer;
use App\Modules\MediaAndGalleries\Services\ThumbnailCacheManager;
use App\Modules\MediaAndGalleries\Support\MediaDatabase;
use App\Modules\MediaAndGalleries\Support\MediaDatabase as DB;
use App\Modules\MediaAndGalleries\Support\QueueRouting;
use Illuminate\Support\Facades\Cache;
use Throwable;

final class GoogleDriveSyncService
{
    public function __construct(
        private readonly MediaStorageProvider $storageProvider,
        private readonly EloquentStorageConnectionRepository $connections,
        private readonly AssetRegistrationRepository $registrations,
        private readonly ThumbnailCacheManager $cacheManager,
        private readonly FaceIndexingIntentPreparer $facePreparer,
    ) {}

    /** @return array{imported: int, existing: int, updated: int, unsupported: int, failed: int, skipped: int, nextCursor: ?string, assetIds: list<string>} */
    public function importFolderPage(AgencyStorageConnection $connection, Gallery $gallery, StorageLinkedFolder $folder, ?string $cursor, int $pageSize, bool $resume): array
    {
        $agencyId = (string) $gallery->agency_id;
        $generation = (int) $connection->lifecycle_generation;
        $checkpoint = StorageSyncCursor::query()->where('agency_id', $agencyId)->where('storage_connection_id', $connection->id)
            ->where('cursor_scope', 'folder_listing')->where('linked_folder_id', $folder->id);
        if ($resume && $cursor === null) {
            $cursor = (clone $checkpoint)->where('connection_generation', $generation)->value('cursor_value');
            if (! is_string($cursor) || $cursor === '') {
                throw new MediaAccessException('There is no saved import page for the current Drive folder.');
            }
        }
        $this->findOrSeedChangesCursor($agencyId, $connection->id, $generation);
        $listing = $this->storageProvider->listFolderItems($agencyId, $connection->id, $folder->external_folder_id, $cursor, $pageSize);
        if ($cursor !== null && $cursor === $listing['nextCursor']) {
            throw new MediaAccessException('Google Drive repeated an import page. Start a new import.');
        }

        [$summary, $thumbnails] = DB::transaction(function () use ($agencyId, $connection, $generation, $gallery, $folder, $listing, $checkpoint): array {
            $active = AgencyStorageConnection::query()->where('agency_id', $agencyId)->whereKey($connection->id)->lockForUpdate()->first();
            if ($active === null || $active->status !== 'active' || (int) $active->lifecycle_generation !== $generation) {
                throw new MediaStorageAuthorizationException('Google Drive changed during this import.', 'connection_superseded', true);
            }

            $current = Gallery::query()->where('agency_id', $agencyId)->whereKey($gallery->id)->lockForUpdate()->first();
            if ($current === null || $current->status === 'archived' || $current->linked_folder_id !== $folder->id
                || $current->storage_connection_id !== $connection->id || (int) $current->lifecycle_generation !== (int) $gallery->lifecycle_generation) {
                throw new MediaAccessException('Gallery storage changed during this import.');
            }

            $summary = ['imported' => 0, 'existing' => 0, 'updated' => 0, 'unsupported' => 0, 'failed' => 0, 'skipped' => 0, 'nextCursor' => $listing['nextCursor'], 'assetIds' => []];
            $thumbnails = [];
            foreach ($listing['items'] as $item) {
                if ($item->accessRevoked || $item->isTrashed || ($item->parentFolderId !== null && $item->parentFolderId !== $folder->external_folder_id)) {
                    $summary['failed']++;

                    continue;
                }
                if (! $this->isEligibleImageDescriptor($item)) {
                    $summary['unsupported']++;

                    continue;
                }

                $result = $this->upsertExternalAssetWithIntents($agencyId, $connection->id, $generation, $current, $folder, $item, 'manual_folder_import');
                $summary[$result['updated'] ? 'updated' : ($result['registered'] ? 'imported' : 'existing')]++;
                $summary['assetIds'][] = $result['assetId'];
                array_push($thumbnails, ...$result['thumbnailIntents']);
            }
            $summary['skipped'] = $summary['failed'] + $summary['unsupported'];
            $folder->forceFill(['last_synced_at' => now(), 'last_error_code' => null])->save();
            $checkpoint->updateOrCreate([
                'agency_id' => $agencyId, 'storage_connection_id' => $connection->id,
                'cursor_scope' => 'folder_listing', 'linked_folder_id' => $folder->id,
            ], ['cursor_value' => $listing['nextCursor'], 'connection_generation' => $generation, 'cursor_updated_at' => now()]);

            return [$summary, $thumbnails];
        });

        $this->dispatchThumbnailJobs($thumbnails);

        return $summary;
    }

    /**
     * Execute bounded paginated inventory for a linked folder after capturing the baseline changes cursor.
     *
     * @param  array{id: string, token: string, generation: int}|null  $claimContext
     * @return array{discovered: int, registered: int, updated: int, unavailable: int, pages: int, hasMore: bool}
     */
    public function runInitialFolderInventory(
        string $agencyId,
        string $linkedFolderId,
        bool $forceFullRecovery = false,
        bool $dispatchThumbnails = true,
        ?array $claimContext = null,
    ): array {
        $folder = StorageLinkedFolder::query()
            ->where('agency_id', $agencyId)
            ->where('id', $linkedFolderId)
            ->first();

        if ($folder === null) {
            throw new MediaAccessException('Linked folder does not exist within agency.');
        }

        $connectionId = (string) $folder->storage_connection_id;

        /** @var array{discovered: int, registered: int, updated: int, unavailable: int, pages: int, hasMore: bool} $result */
        $result = Cache::lock(MediaDatabase::cacheKey('pixera:gdrive:sync:'.$agencyId.':'.$connectionId), 120)
            ->block(30, function () use ($agencyId, $connectionId, $linkedFolderId, $forceFullRecovery, $dispatchThumbnails, $claimContext): array {
                $connection = $this->requireActiveConnection($agencyId, $connectionId);
                $capturedGeneration = (int) $connection->lifecycle_generation;

                $linkedFolder = StorageLinkedFolder::query()
                    ->where('agency_id', $agencyId)
                    ->where('storage_connection_id', $connectionId)
                    ->where('id', $linkedFolderId)
                    ->firstOrFail();

                $galleries = Gallery::query()
                    ->where('agency_id', $agencyId)
                    ->where('storage_connection_id', $connectionId)
                    ->where('linked_folder_id', $linkedFolder->id)
                    ->whereNotIn('status', ['archived', 'deleted'])
                    ->get();

                if ($galleries->isEmpty()) {
                    return ['discovered' => 0, 'registered' => 0, 'updated' => 0, 'unavailable' => 0, 'pages' => 0, 'hasMore' => false];
                }

                try {
                    // Capture baseline changes cursor BEFORE initial inventory page 1 so concurrent additions are never missed.
                    $cursor = $this->findOrSeedChangesCursor($agencyId, $connectionId, $capturedGeneration);
                    unset($cursor);

                    $pageToken = $linkedFolder->inventory_next_page_token;
                    $recoveryStartedAt = $linkedFolder->recovery_started_at;
                    if ($forceFullRecovery && $pageToken === null) {
                        $recoveryStartedAt = now()->toImmutable();
                    }

                    $linkedFolder->forceFill([
                        'sync_status' => 'active',
                        'sync_phase' => 'inventory_running',
                        'sync_started_at' => $linkedFolder->sync_started_at ?? now(),
                        'recovery_started_at' => $forceFullRecovery ? $recoveryStartedAt : null,
                        'last_error_code' => null,
                        'last_error_message' => null,
                    ])->save();

                    $pageSize = max(1, min(100, (int) config('media.sync.inventory_page_size', 100)));
                    $maxPages = max(1, (int) config('media.sync.max_inventory_pages_per_run', 20));
                    $totals = ['discovered' => 0, 'registered' => 0, 'updated' => 0, 'unavailable' => 0, 'pages' => 0, 'hasMore' => false];
                    $thumbIntents = [];

                    for ($page = 0; $page < $maxPages; $page++) {
                        $this->assertClaimAndConnectionActive($agencyId, $connectionId, $capturedGeneration, $claimContext);

                        $listing = $this->storageProvider->listFolderItems(
                            agencyId: $agencyId,
                            connectionId: $connectionId,
                            folderId: (string) $linkedFolder->external_folder_id,
                            cursor: $pageToken,
                            pageSize: $pageSize,
                        );

                        $pageStats = DB::transaction(function () use (
                            $agencyId,
                            $connectionId,
                            $capturedGeneration,
                            $claimContext,
                            $linkedFolder,
                            $galleries,
                            $listing,
                            &$thumbIntents,
                        ): array {
                            $this->assertClaimAndConnectionActive($agencyId, $connectionId, $capturedGeneration, $claimContext);

                            $galleries = Gallery::query()->where('agency_id', $agencyId)
                                ->where('storage_connection_id', $connectionId)->where('linked_folder_id', $linkedFolder->id)
                                ->whereKey($galleries->modelKeys())->whereNotIn('status', ['archived', 'deleted'])
                                ->lockForUpdate()->get();

                            $pageDiscovered = 0;
                            $pageRegistered = 0;
                            $pageUpdated = 0;

                            foreach ($listing['items'] as $item) {
                                if (! $this->isEligibleImageDescriptor($item)) {
                                    continue;
                                }

                                $pageDiscovered++;

                                foreach ($galleries as $gallery) {
                                    $outcome = $this->upsertExternalAssetWithIntents(
                                        agencyId: $agencyId,
                                        connectionId: $connectionId,
                                        capturedGeneration: $capturedGeneration,
                                        gallery: $gallery,
                                        linkedFolder: $linkedFolder,
                                        item: $item,
                                        reason: 'initial_inventory',
                                    );

                                    if ($outcome['registered']) {
                                        $pageRegistered++;
                                    }
                                    if ($outcome['updated']) {
                                        $pageUpdated++;
                                    }
                                    foreach ($outcome['thumbnailIntents'] as $ti) {
                                        $thumbIntents[] = $ti;
                                    }
                                }
                            }

                            $linkedFolder->refresh();
                            $linkedFolder->forceFill([
                                'inventory_next_page_token' => $listing['nextCursor'],
                                'discovered_count' => ((int) $linkedFolder->discovered_count) + $pageDiscovered,
                                'registered_count' => ((int) $linkedFolder->registered_count) + $pageRegistered,
                                'updated_count' => ((int) $linkedFolder->updated_count) + $pageUpdated,
                            ])->save();

                            return ['discovered' => $pageDiscovered, 'registered' => $pageRegistered, 'updated' => $pageUpdated];
                        });

                        $totals['discovered'] += $pageStats['discovered'];
                        $totals['registered'] += $pageStats['registered'];
                        $totals['updated'] += $pageStats['updated'];
                        $totals['pages']++;
                        $pageToken = $listing['nextCursor'];

                        if ($pageToken === null) {
                            break;
                        }
                    }

                    if ($dispatchThumbnails) {
                        $this->dispatchThumbnailJobs($thumbIntents);
                    }

                    // Page budget exhausted cleanly with continuation token committed.
                    if ($pageToken !== null) {
                        $totals['hasMore'] = true;

                        return $totals;
                    }

                    // Reconcile missing assets ONLY after a complete recovery inventory finished all pages.
                    $linkedFolder->refresh();
                    if ($forceFullRecovery && $linkedFolder->recovery_started_at !== null) {
                        $totals['unavailable'] += DB::transaction(function () use (
                            $agencyId,
                            $connectionId,
                            $capturedGeneration,
                            $claimContext,
                            $linkedFolder,
                            $galleries,
                        ): int {
                            $this->assertClaimAndConnectionActive($agencyId, $connectionId, $capturedGeneration, $claimContext);

                            return $this->reconcileMissingAssetsAfterCompleteRecovery(
                                agencyId: $agencyId,
                                connectionId: $connectionId,
                                capturedGeneration: $capturedGeneration,
                                linkedFolder: $linkedFolder,
                                galleries: $galleries->all(),
                            );
                        });
                    }

                    $linkedFolder->refresh();
                    $linkedFolder->forceFill([
                        'sync_phase' => 'syncing',
                        'inventory_next_page_token' => null,
                        'inventory_completed_at' => now(),
                        'recovery_started_at' => null,
                    ])->save();

                    // Drain changes emitted while paginated inventory ran.
                    $changeStats = $this->drainChangesFeedLocked($agencyId, $connectionId, $capturedGeneration, $dispatchThumbnails, $claimContext);
                    $totals['registered'] += $changeStats['registered'];
                    $totals['updated'] += $changeStats['updated'];
                    $totals['unavailable'] += $changeStats['unavailable'];

                    $linkedFolder->refresh();
                    $linkedFolder->forceFill([
                        'sync_status' => 'active',
                        'sync_phase' => 'completed',
                        'last_synced_at' => now(),
                        'last_error_code' => null,
                        'last_error_message' => null,
                    ])->save();

                    return $totals;
                } catch (MediaStorageAuthorizationException $e) {
                    $this->markFolderError($linkedFolder, 'reauth_required', $e->errorCode, 'Google Drive authorization requires attention.');
                    throw $e;
                } catch (Throwable $e) {
                    $this->markFolderError($linkedFolder, 'failed', 'inventory_sync_failed', 'Folder inventory synchronization interrupted.');
                    throw $e;
                }
            });

        return $result;
    }

    /**
     * Drain incremental Google Drive changes for a connection under distributed lock, claim lease, and generation fencing.
     *
     * @param  array{id: string, token: string, generation: int}|null  $claimContext
     * @return array{registered: int, updated: int, unavailable: int, pages: int, hasMore: bool}
     */
    public function drainChangesFeed(
        string $agencyId,
        string $connectionId,
        bool $dispatchThumbnails = true,
        ?array $claimContext = null,
    ): array {
        /** @var array{registered: int, updated: int, unavailable: int, pages: int, hasMore: bool} $result */
        $result = Cache::lock(MediaDatabase::cacheKey('pixera:gdrive:sync:'.$agencyId.':'.$connectionId), 120)
            ->block(30, function () use ($agencyId, $connectionId, $dispatchThumbnails, $claimContext): array {
                $connection = $this->requireActiveConnection($agencyId, $connectionId);
                $capturedGeneration = (int) $connection->lifecycle_generation;

                return $this->drainChangesFeedLocked($agencyId, $connectionId, $capturedGeneration, $dispatchThumbnails, $claimContext);
            });

        return $result;
    }

    /**
     * Mark a gallery asset biometrically excluded in M07 without disturbing unrelated galleries.
     */
    public function markAssetBiometricExcluded(string $agencyId, string $galleryId, string $assetId): void
    {
        GalleryAsset::query()
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $galleryId)
            ->where('id', $assetId)
            ->update([
                'biometric_excluded' => true,
                'biometric_excluded_at' => now(),
                'updated_at' => now(),
            ]);
    }

    /**
     * @param  array{id: string, token: string, generation: int}|null  $claimContext
     * @return array{registered: int, updated: int, unavailable: int, pages: int, hasMore: bool}
     */
    private function drainChangesFeedLocked(
        string $agencyId,
        string $connectionId,
        int $capturedGeneration,
        bool $dispatchThumbnails,
        ?array $claimContext = null,
    ): array {
        $cursor = $this->findOrSeedChangesCursor($agencyId, $connectionId, $capturedGeneration);
        if ((int) $cursor->connection_generation !== $capturedGeneration) {
            // Connection account or lifecycle changed: capture a fresh baseline and run bounded recovery inventory.
            $freshStart = $this->storageProvider->getInitialSyncCursor($agencyId, $connectionId);
            $cursor = $this->connections->saveSyncCursor($agencyId, $connectionId, 'drive_changes', $freshStart, null, $capturedGeneration);
            $this->enqueueBoundedRecoveryForConnection($agencyId, $connectionId, $capturedGeneration);
        }

        $pageSize = max(1, min(100, (int) config('media.sync.changes_page_size', 100)));
        $maxPages = max(1, (int) config('media.sync.max_changes_pages_per_run', 20));
        $pageToken = $cursor->pending_next_page_token ?: $cursor->cursor_value;

        $stats = ['registered' => 0, 'updated' => 0, 'unavailable' => 0, 'pages' => 0, 'hasMore' => false];
        $thumbIntents = [];

        for ($page = 0; $page < $maxPages; $page++) {
            $this->assertClaimAndConnectionActive($agencyId, $connectionId, $capturedGeneration, $claimContext);

            try {
                $batch = $this->storageProvider->listChanges($agencyId, $connectionId, $pageToken, $pageSize);
            } catch (MediaStorageProviderException $e) {
                if ($e->errorCode === 'drive_cursor_expired' || $e->httpStatus === 410) {
                    $freshStart = $this->storageProvider->getInitialSyncCursor($agencyId, $connectionId);
                    $this->connections->saveSyncCursor($agencyId, $connectionId, 'drive_changes', $freshStart, null, $capturedGeneration);
                    $this->enqueueBoundedRecoveryForConnection($agencyId, $connectionId, $capturedGeneration);

                    return $stats;
                }
                throw $e;
            }

            $batchOutcome = $this->applyChangeBatchTransactionally(
                agencyId: $agencyId,
                connectionId: $connectionId,
                capturedGeneration: $capturedGeneration,
                claimContext: $claimContext,
                cursorId: (string) $cursor->id,
                batch: $batch,
            );

            $stats['registered'] += $batchOutcome['registered'];
            $stats['updated'] += $batchOutcome['updated'];
            $stats['unavailable'] += $batchOutcome['unavailable'];
            $stats['pages']++;
            foreach ($batchOutcome['thumbnailIntents'] as $ti) {
                $thumbIntents[] = $ti;
            }

            $cursor->refresh();
            $pageToken = $batch->nextCursor;

            if (! $batch->hasMore) {
                $stats['hasMore'] = false;
                break;
            }

            if ($page === ($maxPages - 1)) {
                $stats['hasMore'] = true;
            }
        }

        if ($dispatchThumbnails) {
            $this->dispatchThumbnailJobs($thumbIntents);
        }

        return $stats;
    }

    /**
     * @param  array{id: string, token: string, generation: int}|null  $claimContext
     * @return array{registered: int, updated: int, unavailable: int, thumbnailIntents: list<array{agencyId: string, galleryId: string, assetId: string, version: int, variant: string, intentId: string}>}
     */
    private function applyChangeBatchTransactionally(
        string $agencyId,
        string $connectionId,
        int $capturedGeneration,
        ?array $claimContext,
        string $cursorId,
        StorageChangeBatch $batch,
    ): array {
        return DB::transaction(function () use ($agencyId, $connectionId, $capturedGeneration, $claimContext, $cursorId, $batch): array {
            $this->assertClaimAndConnectionActive($agencyId, $connectionId, $capturedGeneration, $claimContext);

            $linkedFolders = StorageLinkedFolder::query()
                ->where('agency_id', $agencyId)
                ->where('storage_connection_id', $connectionId)
                ->get();

            /** @var array<string, StorageLinkedFolder> $foldersByExternalId */
            $foldersByExternalId = [];
            /** @var array<string, StorageLinkedFolder> $foldersById */
            $foldersById = [];
            foreach ($linkedFolders as $folder) {
                $foldersByExternalId[(string) $folder->external_folder_id] = $folder;
                $foldersById[(string) $folder->id] = $folder;
            }

            $galleriesByFolderId = Gallery::query()
                ->where('agency_id', $agencyId)
                ->where('storage_connection_id', $connectionId)
                ->whereNotIn('status', ['archived', 'deleted'])
                ->whereNotNull('linked_folder_id')
                ->get()
                ->groupBy('linked_folder_id');

            $registered = 0;
            $updated = 0;
            $unavailable = 0;
            $thumbIntents = [];
            $touchedFolderIds = [];

            foreach ($batch->removedFileIds as $removedFileId) {
                $unavailable += $this->markExternalFileUnavailable(
                    agencyId: $agencyId,
                    connectionId: $connectionId,
                    capturedGeneration: $capturedGeneration,
                    externalFileId: $removedFileId,
                    foldersById: $foldersById,
                    reason: 'drive_removed',
                    touchedFolderIds: $touchedFolderIds,
                );
            }

            foreach ($batch->items as $item) {
                if ($item->isFolder) {
                    continue;
                }

                if ($item->isTrashed || $item->accessRevoked) {
                    $unavailable += $this->markExternalFileUnavailable(
                        agencyId: $agencyId,
                        connectionId: $connectionId,
                        capturedGeneration: $capturedGeneration,
                        externalFileId: $item->externalFileId,
                        foldersById: $foldersById,
                        reason: $item->isTrashed ? 'drive_trashed' : 'drive_access_revoked',
                        touchedFolderIds: $touchedFolderIds,
                    );

                    continue;
                }

                $existingObject = StorageObject::query()
                    ->where('agency_id', $agencyId)
                    ->where('storage_connection_id', $connectionId)
                    ->where('external_file_id', $item->externalFileId)
                    ->first();

                if ($existingObject !== null) {
                    $assetsOnObject = GalleryAsset::query()
                        ->where('agency_id', $agencyId)
                        ->where('storage_object_id', $existingObject->id)
                        ->whereIn('publication_status', ['draft', 'published', 'hidden'])
                        ->with('gallery')
                        ->get();

                    foreach ($assetsOnObject as $existingAsset) {
                        $assetGallery = $existingAsset->gallery;
                        if (! $assetGallery instanceof Gallery || $assetGallery->linked_folder_id === null) {
                            continue;
                        }
                        $galleryFolder = $foldersById[(string) $assetGallery->linked_folder_id] ?? null;
                        if ($galleryFolder === null) {
                            continue;
                        }

                        if ($item->parentFolderId !== null && $galleryFolder->external_folder_id !== $item->parentFolderId) {
                            $this->markAssetUnavailablePreservingPublicationIntent($existingAsset);
                            $this->facePreparer->prepareRemovalForAsset($agencyId, $assetGallery, $existingAsset, $capturedGeneration, 'moved_out_of_linked_folder');
                            $galleryFolder->increment('unavailable_count');
                            $touchedFolderIds[(string) $galleryFolder->id] = true;
                            $unavailable++;
                        }
                    }
                }

                if ($item->parentFolderId === null || ! isset($foldersByExternalId[$item->parentFolderId])) {
                    if ($existingObject !== null) {
                        $stillUsed = GalleryAsset::query()
                            ->where('agency_id', $agencyId)
                            ->where('storage_object_id', $existingObject->id)
                            ->whereIn('publication_status', ['draft', 'published', 'hidden'])
                            ->exists();
                        if (! $stillUsed) {
                            $existingObject->forceFill(['status' => 'inactive', 'external_parent_folder_id' => $item->parentFolderId])->save();
                            $this->cacheManager->invalidateObjectVersions($agencyId, (string) $existingObject->id);
                        }
                    }

                    continue;
                }

                if (! $this->isEligibleImageDescriptor($item)) {
                    continue;
                }

                $targetFolder = $foldersByExternalId[$item->parentFolderId];
                $touchedFolderIds[(string) $targetFolder->id] = true;
                $targetGalleries = $galleriesByFolderId->get((string) $targetFolder->id);

                if ($targetGalleries === null || $targetGalleries->isEmpty()) {
                    continue;
                }

                $discoveredIncremented = false;
                foreach ($targetGalleries as $gallery) {
                    $outcome = $this->upsertExternalAssetWithIntents(
                        agencyId: $agencyId,
                        connectionId: $connectionId,
                        capturedGeneration: $capturedGeneration,
                        gallery: $gallery,
                        linkedFolder: $targetFolder,
                        item: $item,
                        reason: 'drive_change_feed',
                    );

                    if ($outcome['registered']) {
                        $registered++;
                        $targetFolder->increment('registered_count');
                        if (! $discoveredIncremented) {
                            $targetFolder->increment('discovered_count');
                            $discoveredIncremented = true;
                        }
                    }
                    if ($outcome['updated']) {
                        $updated++;
                        $targetFolder->increment('updated_count');
                    }
                    foreach ($outcome['thumbnailIntents'] as $ti) {
                        $thumbIntents[] = $ti;
                    }
                }
            }

            foreach (array_keys($touchedFolderIds) as $touchedId) {
                StorageLinkedFolder::query()
                    ->where('agency_id', $agencyId)
                    ->where('id', $touchedId)
                    ->whereNull('recovery_started_at')
                    ->update([
                        'sync_phase' => 'completed',
                        'last_synced_at' => now(),
                        'last_error_code' => null,
                        'last_error_message' => null,
                        'updated_at' => now(),
                    ]);
            }

            if (! $batch->hasMore) {
                StorageLinkedFolder::query()
                    ->where('agency_id', $agencyId)
                    ->where('storage_connection_id', $connectionId)
                    ->where('sync_phase', 'syncing')
                    ->whereNull('recovery_started_at')
                    ->update([
                        'sync_phase' => 'completed',
                        'last_synced_at' => now(),
                        'last_error_code' => null,
                        'last_error_message' => null,
                        'updated_at' => now(),
                    ]);
            }

            $cursorRow = StorageSyncCursor::query()
                ->where('agency_id', $agencyId)
                ->where('id', $cursorId)
                ->firstOrFail();

            if ($batch->hasMore) {
                $cursorRow->forceFill([
                    'pending_next_page_token' => $batch->nextCursor,
                    'connection_generation' => $capturedGeneration,
                    'last_reconciled_at' => now(),
                ])->save();
            } else {
                $cursorRow->forceFill([
                    'cursor_value' => $batch->nextCursor ?? $cursorRow->cursor_value,
                    'pending_next_page_token' => null,
                    'connection_generation' => $capturedGeneration,
                    'cursor_updated_at' => now(),
                    'last_reconciled_at' => now(),
                ])->save();
            }

            return [
                'registered' => $registered,
                'updated' => $updated,
                'unavailable' => $unavailable,
                'thumbnailIntents' => $thumbIntents,
            ];
        });
    }

    /**
     * @return array{registered: bool, updated: bool, assetId: string, thumbnailIntents: list<array{agencyId: string, galleryId: string, assetId: string, version: int, variant: string, intentId: string}>}
     */
    private function upsertExternalAssetWithIntents(
        string $agencyId,
        string $connectionId,
        int $capturedGeneration,
        Gallery $gallery,
        StorageLinkedFolder $linkedFolder,
        StorageItemDescriptor $item,
        string $reason,
    ): array {
        $existingObject = StorageObject::query()
            ->where('agency_id', $agencyId)
            ->where('storage_connection_id', $connectionId)
            ->where('external_file_id', $item->externalFileId)
            ->first();

        $existingAsset = $existingObject !== null
            ? GalleryAsset::query()
                ->where('agency_id', $agencyId)
                ->where('gallery_id', $gallery->id)
                ->where('storage_object_id', $existingObject->id)
                ->first()
            : null;

        $previousVersion = $existingAsset !== null ? (int) $existingAsset->current_version : 0;
        $previousStatus = $existingAsset?->publication_status;
        $checksum = $this->resolveItemChecksum($item);
        $defaultPubStatus = (string) config('media.storage.default_import_publication_status', 'published');

        $asset = $this->registrations->registerExternalAsset(
            agencyId: $agencyId,
            galleryId: (string) $gallery->id,
            storageConnectionId: $connectionId,
            sourceKind: $this->storageProvider->provider()->value,
            externalFileId: $item->externalFileId,
            originalFilename: $item->name,
            mimeType: $item->mimeType,
            byteSize: $item->byteSize,
            contentChecksum: $checksum,
            width: $item->width,
            height: $item->height,
            externalRevisionId: $item->externalVersion,
            privateStoragePath: null,
            publicationStatus: $defaultPubStatus,
            externalParentFolderId: $item->parentFolderId ?? $linkedFolder->external_folder_id,
        );

        $isNewRegistration = $existingAsset === null || $previousStatus === 'unavailable';
        $isVersionUpdated = $existingAsset !== null && (int) $asset->current_version > $previousVersion;

        if ($isVersionUpdated) {
            $this->cacheManager->invalidateObjectVersions(
                agencyId: $agencyId,
                storageObjectId: (string) $asset->storage_object_id,
                keepVersion: (int) $asset->current_version,
            );
        }

        $thumbnailIntents = [];
        if ($isNewRegistration || $isVersionUpdated) {
            foreach (['thumb_sm', 'thumb_md'] as $variantName) {
                $thumbIntent = $this->connections->enqueueDetailedWorkIntent(
                    agencyId: $agencyId,
                    storageConnectionId: $connectionId,
                    intentType: 'generate_thumbnail',
                    dedupeKey: 'thumb:'.$asset->id.':v'.$asset->current_version.':'.$variantName,
                    linkedFolderId: (string) $linkedFolder->id,
                    targetId: (string) $asset->id,
                    assetVersion: (int) $asset->current_version,
                    variant: $variantName,
                    connectionGeneration: $capturedGeneration,
                    galleryLifecycleGeneration: (int) $gallery->lifecycle_generation,
                    payload: [
                        'gallery_id' => (string) $gallery->id,
                        'asset_id' => (string) $asset->id,
                        'asset_version' => (int) $asset->current_version,
                        'variant' => $variantName,
                    ],
                );
                $thumbnailIntents[] = [
                    'agencyId' => $agencyId,
                    'galleryId' => (string) $gallery->id,
                    'assetId' => (string) $asset->id,
                    'version' => (int) $asset->current_version,
                    'variant' => $variantName,
                    'intentId' => (string) $thumbIntent->id,
                ];
            }

            $this->facePreparer->prepareForAsset(
                agencyId: $agencyId,
                gallery: $gallery,
                asset: $asset,
                connectionGeneration: $capturedGeneration,
                reason: $isVersionUpdated ? 'asset_version_updated' : $reason,
                obsoleteVersionToRemove: $isVersionUpdated ? $previousVersion : null,
            );
        }

        return [
            'registered' => $isNewRegistration,
            'updated' => $isVersionUpdated,
            'assetId' => (string) $asset->id,
            'thumbnailIntents' => $thumbnailIntents,
        ];
    }

    /**
     * @param  array<string, StorageLinkedFolder>  $foldersById
     * @param  array<string, bool>  $touchedFolderIds
     */
    private function markExternalFileUnavailable(
        string $agencyId,
        string $connectionId,
        int $capturedGeneration,
        string $externalFileId,
        array $foldersById,
        string $reason,
        array &$touchedFolderIds,
    ): int {
        $object = StorageObject::query()
            ->where('agency_id', $agencyId)
            ->where('storage_connection_id', $connectionId)
            ->where('external_file_id', $externalFileId)
            ->first();

        if ($object === null) {
            return 0;
        }

        if ($object->status !== 'inactive') {
            $object->forceFill(['status' => 'inactive'])->save();
        }
        $this->cacheManager->invalidateObjectVersions($agencyId, (string) $object->id);

        $assets = GalleryAsset::query()
            ->where('agency_id', $agencyId)
            ->where('storage_object_id', $object->id)
            ->whereIn('publication_status', ['draft', 'published', 'hidden'])
            ->with('gallery')
            ->get();

        $count = 0;
        foreach ($assets as $asset) {
            $this->markAssetUnavailablePreservingPublicationIntent($asset);
            $count++;

            $gallery = $asset->gallery;
            if ($gallery instanceof Gallery) {
                $this->facePreparer->prepareRemovalForAsset($agencyId, $gallery, $asset, $capturedGeneration, $reason);
                if ($gallery->linked_folder_id !== null && isset($foldersById[(string) $gallery->linked_folder_id])) {
                    $foldersById[(string) $gallery->linked_folder_id]->increment('unavailable_count');
                    $touchedFolderIds[(string) $gallery->linked_folder_id] = true;
                }
            }
        }

        return $count;
    }

    /**
     * @param  list<Gallery>  $galleries
     */
    private function reconcileMissingAssetsAfterCompleteRecovery(
        string $agencyId,
        string $connectionId,
        int $capturedGeneration,
        StorageLinkedFolder $linkedFolder,
        array $galleries,
    ): int {
        $recoveryStartedAt = $linkedFolder->recovery_started_at;
        if ($recoveryStartedAt === null) {
            return 0;
        }

        $count = 0;
        foreach ($galleries as $gallery) {
            $assets = GalleryAsset::query()
                ->where('agency_id', $agencyId)
                ->where('gallery_id', $gallery->id)
                ->whereIn('publication_status', ['draft', 'published', 'hidden'])
                ->where(function ($q) use ($recoveryStartedAt): void {
                    $q->whereNull('last_synced_at')->orWhere('last_synced_at', '<', $recoveryStartedAt);
                })
                ->with('storageObject')
                ->get();

            foreach ($assets as $asset) {
                $object = $asset->storageObject;
                if (! $object instanceof StorageObject || $object->storage_connection_id !== $connectionId || $object->external_file_id === null) {
                    continue;
                }

                $this->markAssetUnavailablePreservingPublicationIntent($asset);
                $this->facePreparer->prepareRemovalForAsset($agencyId, $gallery, $asset, $capturedGeneration, 'missing_in_full_recovery');
                $this->cacheManager->invalidateObjectVersions($agencyId, (string) $object->id);
                $linkedFolder->increment('unavailable_count');
                $count++;
            }
        }

        return $count;
    }

    private function markAssetUnavailablePreservingPublicationIntent(GalleryAsset $asset): void
    {
        $intentional = in_array((string) $asset->publication_status, ['draft', 'published', 'hidden'], true)
            ? (string) $asset->publication_status
            : $asset->last_intentional_publication_status;

        $asset->forceFill([
            'last_intentional_publication_status' => $intentional,
            'publication_status' => 'unavailable',
        ])->save();
    }

    private function findOrSeedChangesCursor(string $agencyId, string $connectionId, int $capturedGeneration): StorageSyncCursor
    {
        $existing = StorageSyncCursor::query()
            ->where('agency_id', $agencyId)
            ->where('storage_connection_id', $connectionId)
            ->where('cursor_scope', 'drive_changes')
            ->whereNull('linked_folder_id')
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $startCursor = $this->storageProvider->getInitialSyncCursor($agencyId, $connectionId);

        return $this->connections->saveSyncCursor($agencyId, $connectionId, 'drive_changes', $startCursor, null, $capturedGeneration);
    }

    private function enqueueBoundedRecoveryForConnection(string $agencyId, string $connectionId, int $capturedGeneration): void
    {
        $folders = StorageLinkedFolder::query()
            ->where('agency_id', $agencyId)
            ->where('storage_connection_id', $connectionId)
            ->where('sync_status', 'active')
            ->get();

        foreach ($folders as $folder) {
            $intent = $this->connections->enqueueDetailedWorkIntent(
                agencyId: $agencyId,
                storageConnectionId: $connectionId,
                intentType: 'drive_full_recovery',
                dedupeKey: 'recovery:'.$folder->id.':g'.$capturedGeneration,
                linkedFolderId: (string) $folder->id,
                connectionGeneration: $capturedGeneration,
            );
            DB::afterCommit(static function () use ($agencyId, $connectionId, $folder, $intent): void {
                SyncLinkedFolderInventoryJob::dispatch($agencyId, $connectionId, (string) $folder->id, (string) $intent->id, true)
                    ->onConnection(QueueRouting::connectionFor('drive_sync'))
                    ->onQueue(QueueRouting::queueName('drive_sync'));
            });
        }
    }

    private function requireActiveConnection(string $agencyId, string $connectionId): AgencyStorageConnection
    {
        $connection = AgencyStorageConnection::query()
            ->where('agency_id', $agencyId)
            ->where('id', $connectionId)
            ->where('status', 'active')
            ->first();

        if ($connection === null) {
            throw new MediaStorageAuthorizationException('Google Drive connection is inactive or revoked.', 'connection_inactive', true);
        }

        return $connection;
    }

    /**
     * @param  array{id: string, token: string, generation: int}|null  $claimContext
     */
    private function assertClaimAndConnectionActive(
        string $agencyId,
        string $connectionId,
        int $capturedGeneration,
        ?array $claimContext,
    ): void {
        $current = AgencyStorageConnection::query()
            ->where('agency_id', $agencyId)
            ->where('id', $connectionId)
            ->first();

        if ($current === null || $current->status !== 'active' || (int) $current->lifecycle_generation !== $capturedGeneration) {
            throw new MediaStorageAuthorizationException('Google Drive connection was revoked or replaced during synchronization.', 'connection_superseded', true);
        }

        if ($claimContext !== null && ! $this->connections->hasValidClaimOwnership(
            agencyId: $agencyId,
            workIntentId: $claimContext['id'],
            claimNonce: $claimContext['token'],
            claimGeneration: $claimContext['generation'],
        )) {
            throw new MediaStorageAuthorizationException('Work intent claim ownership or lease expired before commit.', 'claim_lease_lost', false);
        }
    }

    private function isEligibleImageDescriptor(StorageItemDescriptor $item): bool
    {
        if ($item->isFolder || $item->isTrashed || $item->accessRevoked) {
            return false;
        }

        /** @var list<string> $allowedMimes */
        $allowedMimes = config('media.storage.allowed_mime_types', ['image/jpeg', 'image/png', 'image/webp']);
        $maxBytes = (int) config('media.storage.max_upload_bytes', 26214400);

        return in_array($item->mimeType, $allowedMimes, true)
            && $item->byteSize > 0
            && $item->byteSize <= $maxBytes;
    }

    private function resolveItemChecksum(StorageItemDescriptor $item): string
    {
        if (is_string($item->contentChecksum) && trim($item->contentChecksum) !== '') {
            return trim($item->contentChecksum);
        }

        $version = $item->externalVersion ?? ($item->modifiedAt?->format('U') ?? '1');

        return 'meta:'.hash('sha256', $item->externalFileId.'|'.$version.'|'.$item->byteSize);
    }

    private function markFolderError(StorageLinkedFolder $folder, string $phase, string $code, string $message): void
    {
        $folder->forceFill([
            'sync_phase' => $phase,
            'last_error_code' => substr($code, 0, 64),
            'last_error_message' => substr($message, 0, 255),
            'failed_count' => ((int) $folder->failed_count) + 1,
        ])->save();
    }

    /**
     * @param  list<array{agencyId: string, galleryId: string, assetId: string, version: int, variant: string, intentId: string}>  $intents
     */
    private function dispatchThumbnailJobs(array $intents): void
    {
        $connection = QueueRouting::connectionFor('media_processing');
        $queue = QueueRouting::queueName('media_processing');

        foreach ($intents as $intent) {
            GenerateAssetThumbnailsJob::dispatch(
                $intent['agencyId'],
                $intent['galleryId'],
                $intent['assetId'],
                $intent['version'],
                $intent['variant'],
                $intent['intentId'],
            )->onConnection($connection)->onQueue($queue);
        }
    }
}
