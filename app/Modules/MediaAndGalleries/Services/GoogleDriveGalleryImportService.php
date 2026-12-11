<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Services;

use App\Modules\MediaAndGalleries\Contracts\MediaStorageProvider;
use App\Modules\MediaAndGalleries\Contracts\StorageConnectionRepository;
use App\Modules\MediaAndGalleries\DTOs\StorageItemDescriptor;
use App\Modules\MediaAndGalleries\Exceptions\MediaAccessException;
use App\Modules\MediaAndGalleries\Exceptions\MediaStorageAuthorizationException;
use App\Modules\MediaAndGalleries\Models\AgencyStorageConnection;
use App\Modules\MediaAndGalleries\Models\Gallery;
use App\Modules\MediaAndGalleries\Models\StorageLinkedFolder;
use App\Modules\MediaAndGalleries\Models\StorageSyncCursor;
use App\Modules\MediaAndGalleries\Services\GoogleDrive\GoogleDriveSyncService;
use App\Modules\MediaAndGalleries\Services\Providers\GoogleDriveAdapter;
use App\Modules\MediaAndGalleries\Support\MediaDatabase as DB;

final class GoogleDriveGalleryImportService
{
    public function __construct(
        private readonly MediaStorageProvider $storageProvider,
        private readonly StorageConnectionRepository $connections,
        private readonly GoogleDriveSyncService $sync,
    ) {}

    /**
     * @return array{items: list<StorageItemDescriptor>, nextCursor: ?string}
     */
    public function browseAuthorizedFolders(string $agencyId, string $parentFolderId = 'root', ?string $cursor = null, int $pageSize = 50): array
    {
        $connection = $this->requireActiveConnection($agencyId);

        if ($this->storageProvider instanceof GoogleDriveAdapter) {
            return $this->storageProvider->listAuthorizedFolders($agencyId, $connection->id, $parentFolderId, $cursor, $pageSize);
        }

        $listing = $this->storageProvider->listFolderItems($agencyId, $connection->id, $parentFolderId, $cursor, $pageSize);

        return [
            'items' => array_values(array_filter(
                $listing['items'],
                static fn (StorageItemDescriptor $item): bool => $item->isFolder,
            )),
            'nextCursor' => $listing['nextCursor'],
        ];
    }

    public function linkFolderToGallery(string $agencyId, string $galleryId, string $externalFolderId, ?string $expectedFolderName = null): StorageLinkedFolder
    {
        $connection = $this->requireActiveConnection($agencyId);
        $gallery = $this->requireGallery($agencyId, $galleryId);

        $folderMeta = $this->storageProvider->getFileMetadata($agencyId, $connection->id, $externalFolderId);
        if (! $folderMeta->isFolder || $folderMeta->isTrashed || $folderMeta->accessRevoked) {
            throw new MediaAccessException('Selected Google Drive item is not an active accessible folder.');
        }

        $resolvedName = trim((string) ($expectedFolderName ?? $folderMeta->name));
        if ($resolvedName === '') {
            $resolvedName = $folderMeta->name;
        }

        return $this->associateFolder($agencyId, $connection, $gallery, $folderMeta, $resolvedName);
    }

    public function createAndLinkFolder(string $agencyId, string $galleryId, string $folderName): StorageLinkedFolder
    {
        $connection = $this->requireActiveConnection($agencyId);
        $gallery = $this->requireGallery($agencyId, $galleryId);
        $folder = $this->storageProvider instanceof GoogleDriveAdapter
            ? $this->storageProvider->ensureGalleryFolder($agencyId, $connection->id, $galleryId, $folderName)
            : $this->storageProvider->ensureFolder($agencyId, $connection->id, $folderName);

        return $this->associateFolder($agencyId, $connection, $gallery, $folder, $folder->name);
    }

    private function associateFolder(string $agencyId, AgencyStorageConnection $connection, Gallery $gallery, StorageItemDescriptor $folder, string $folderName): StorageLinkedFolder
    {
        return DB::transaction(function () use ($agencyId, $connection, $gallery, $folder, $folderName): StorageLinkedFolder {
            $active = AgencyStorageConnection::query()->where('agency_id', $agencyId)->whereKey($connection->id)->lockForUpdate()->first();
            if ($active === null || $active->status !== 'active' || (int) $active->lifecycle_generation !== (int) $connection->lifecycle_generation) {
                throw new MediaStorageAuthorizationException('Google Drive changed. Reopen the folder picker.', 'connection_superseded', true);
            }
            $current = $this->requireGallery($agencyId, $gallery->id, lock: true);
            if ((int) $current->lifecycle_generation !== (int) $gallery->lifecycle_generation || $current->linked_folder_id !== $gallery->linked_folder_id) {
                throw new MediaAccessException('Gallery storage changed. Reopen the folder picker.');
            }
            $linkedFolder = $this->connections->linkFolder(
                agencyId: $agencyId,
                storageConnectionId: $connection->id,
                externalFolderId: $folder->externalFileId,
                folderName: $folderName,
            );
            if (Gallery::query()->where('agency_id', $agencyId)->where('linked_folder_id', $linkedFolder->id)->whereKeyNot($gallery->id)->exists()) {
                throw new MediaAccessException('This Google Drive folder is linked to another gallery.');
            }
            if ($current->linked_folder_id !== null && $current->linked_folder_id !== $linkedFolder->id) {
                StorageSyncCursor::query()->where('agency_id', $agencyId)->where('linked_folder_id', $current->linked_folder_id)
                    ->where('cursor_scope', 'folder_listing')->update(['cursor_value' => null]);
            }
            $current->forceFill([
                'storage_connection_id' => $connection->id,
                'linked_folder_id' => $linkedFolder->id,
            ])->save();

            return $linkedFolder;
        });
    }

    /**
     * @return array{imported: int, existing: int, updated: int, unsupported: int, failed: int, skipped: int, nextCursor: ?string, assetIds: list<string>}
     */
    public function importFolderPage(
        string $agencyId,
        string $galleryId,
        string $linkedFolderId,
        ?string $cursor = null,
        int $pageSize = 100,
        ?int $connectionGeneration = null,
        ?int $galleryGeneration = null,
        bool $resume = false,
    ): array {
        $connection = $this->requireActiveConnection($agencyId);
        $gallery = $this->requireGallery($agencyId, $galleryId);
        if (($connectionGeneration !== null && $connectionGeneration !== (int) $connection->lifecycle_generation)
            || ($galleryGeneration !== null && $galleryGeneration !== (int) $gallery->lifecycle_generation)) {
            throw new MediaAccessException('Gallery storage changed. Start a new import.');
        }

        $linkedFolder = StorageLinkedFolder::query()
            ->where('agency_id', $agencyId)
            ->where('storage_connection_id', $connection->id)
            ->where('id', $linkedFolderId)
            ->first();

        if ($linkedFolder === null || $gallery->linked_folder_id !== $linkedFolder->id) {
            throw new MediaAccessException('Target Google Drive folder is not linked to this gallery.');
        }

        return $this->sync->importFolderPage($connection, $gallery, $linkedFolder, $cursor, $pageSize, $resume);
    }

    private function requireActiveConnection(string $agencyId): AgencyStorageConnection
    {
        $connection = $this->connections->findActiveForAgency($agencyId);
        if ($connection === null) {
            throw new MediaStorageAuthorizationException('Agency does not have an active Google Drive connection.', 'connection_inactive', true);
        }

        return $connection;
    }

    private function requireGallery(string $agencyId, string $galleryId, bool $lock = false): Gallery
    {
        $query = Gallery::query()->where('agency_id', $agencyId)->whereKey($galleryId);
        $gallery = ($lock ? $query->lockForUpdate() : $query)->first();

        if ($gallery === null) {
            throw new MediaAccessException('Gallery does not exist within target agency.');
        }

        if ($gallery->status === 'archived') {
            throw new MediaAccessException('Archived galleries cannot change Google Drive storage.');
        }

        return $gallery;
    }
}
