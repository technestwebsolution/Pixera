<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Services;

use App\Modules\MediaAndGalleries\Contracts\AssetRegistrationRepository;
use App\Modules\MediaAndGalleries\Contracts\MediaStorageProvider;
use App\Modules\MediaAndGalleries\Contracts\StorageConnectionRepository;
use App\Modules\MediaAndGalleries\DTOs\StorageItemDescriptor;
use App\Modules\MediaAndGalleries\Exceptions\MediaAccessException;
use App\Modules\MediaAndGalleries\Exceptions\MediaStorageAuthorizationException;
use App\Modules\MediaAndGalleries\Models\AgencyStorageConnection;
use App\Modules\MediaAndGalleries\Models\Gallery;
use App\Modules\MediaAndGalleries\Models\GalleryAsset;
use App\Modules\MediaAndGalleries\Models\StorageLinkedFolder;
use App\Modules\MediaAndGalleries\Services\Providers\GoogleDriveAdapter;
use App\Modules\MediaAndGalleries\Support\MediaDatabase as DB;

final class GoogleDriveGalleryImportService
{
    public function __construct(
        private readonly MediaStorageProvider $storageProvider,
        private readonly StorageConnectionRepository $connections,
        private readonly AssetRegistrationRepository $registrations,
        private readonly ?FaceIndexingIntentPreparer $facePreparer = null,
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

        return DB::transaction(function () use ($agencyId, $connection, $gallery, $folderMeta, $resolvedName): StorageLinkedFolder {
            $linkedFolder = $this->connections->linkFolder(
                agencyId: $agencyId,
                storageConnectionId: $connection->id,
                externalFolderId: $folderMeta->externalFileId,
                folderName: $resolvedName,
            );

            $gallery->forceFill([
                'storage_connection_id' => $connection->id,
                'linked_folder_id' => $linkedFolder->id,
            ])->save();

            return $linkedFolder;
        });
    }

    public function createAndLinkFolder(string $agencyId, string $galleryId, string $folderName): StorageLinkedFolder
    {
        $connection = $this->requireActiveConnection($agencyId);
        $gallery = $this->requireGallery($agencyId, $galleryId);
        $folder = $this->storageProvider->ensureFolder($agencyId, $connection->id, $folderName);

        return DB::transaction(function () use ($agencyId, $connection, $gallery, $folder): StorageLinkedFolder {
            $linkedFolder = $this->connections->linkFolder(
                agencyId: $agencyId,
                storageConnectionId: $connection->id,
                externalFolderId: $folder->externalFileId,
                folderName: $folder->name,
            );

            $gallery->forceFill([
                'storage_connection_id' => $connection->id,
                'linked_folder_id' => $linkedFolder->id,
            ])->save();

            return $linkedFolder;
        });
    }

    /**
     * @return array{imported: int, skipped: int, nextCursor: ?string, assetIds: list<string>}
     */
    public function importFolderPage(
        string $agencyId,
        string $galleryId,
        string $linkedFolderId,
        ?string $cursor = null,
        int $pageSize = 100,
    ): array {
        $connection = $this->requireActiveConnection($agencyId);
        $gallery = $this->requireGallery($agencyId, $galleryId);

        $linkedFolder = StorageLinkedFolder::query()
            ->where('agency_id', $agencyId)
            ->where('storage_connection_id', $connection->id)
            ->where('id', $linkedFolderId)
            ->first();

        if ($linkedFolder === null || $gallery->linked_folder_id !== $linkedFolder->id) {
            throw new MediaAccessException('Target Google Drive folder is not linked to this gallery.');
        }

        // Seed baseline drive changes cursor for future Phase E incremental sync without activating polling.
        $existingCursor = DB::table('storage_sync_cursors')
            ->where('agency_id', $agencyId)
            ->where('storage_connection_id', $connection->id)
            ->where('cursor_scope', 'drive_changes')
            ->whereNull('linked_folder_id')
            ->exists();

        if (! $existingCursor) {
            $startCursor = $this->storageProvider->getInitialSyncCursor($agencyId, $connection->id);
            $this->connections->saveSyncCursor($agencyId, $connection->id, 'drive_changes', $startCursor, null);
        }

        $listing = $this->storageProvider->listFolderItems(
            agencyId: $agencyId,
            connectionId: $connection->id,
            folderId: $linkedFolder->external_folder_id,
            cursor: $cursor,
            pageSize: $pageSize,
        );

        /** @var list<string> $allowedMimes */
        $allowedMimes = config('media.storage.allowed_mime_types', ['image/jpeg', 'image/png', 'image/webp']);
        $maxBytes = (int) config('media.storage.max_upload_bytes', 26214400);
        $defaultPubStatus = (string) config('media.storage.default_import_publication_status', 'published');
        $facePreparer = $this->facePreparer ?? app(FaceIndexingIntentPreparer::class);

        $imported = 0;
        $skipped = 0;
        $assetIds = [];

        foreach ($listing['items'] as $item) {
            if ($item->isFolder || $item->isTrashed || $item->accessRevoked) {
                $skipped++;

                continue;
            }

            if (! in_array($item->mimeType, $allowedMimes, true) || $item->byteSize <= 0 || $item->byteSize > $maxBytes) {
                $skipped++;

                continue;
            }

            $checksum = $this->resolveItemChecksum($item);

            /** @var GalleryAsset $asset */
            $asset = $this->registrations->registerExternalAsset(
                agencyId: $agencyId,
                galleryId: $gallery->id,
                storageConnectionId: $connection->id,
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

            $facePreparer->prepareForAsset(
                agencyId: $agencyId,
                gallery: $gallery,
                asset: $asset,
                connectionGeneration: (int) $connection->lifecycle_generation,
                reason: 'manual_folder_import',
            );

            $imported++;
            $assetIds[] = $asset->id;
        }

        $linkedFolder->forceFill(['last_synced_at' => now(), 'last_error_code' => null])->save();

        return [
            'imported' => $imported,
            'skipped' => $skipped,
            'nextCursor' => $listing['nextCursor'],
            'assetIds' => $assetIds,
        ];
    }

    private function requireActiveConnection(string $agencyId): AgencyStorageConnection
    {
        $connection = $this->connections->findActiveForAgency($agencyId);
        if ($connection === null) {
            throw new MediaStorageAuthorizationException('Agency does not have an active Google Drive connection.', 'connection_inactive', true);
        }

        return $connection;
    }

    private function requireGallery(string $agencyId, string $galleryId): Gallery
    {
        $gallery = Gallery::query()
            ->where('agency_id', $agencyId)
            ->where('id', $galleryId)
            ->first();

        if ($gallery === null) {
            throw new MediaAccessException('Gallery does not exist within target agency.');
        }

        return $gallery;
    }

    private function resolveItemChecksum(StorageItemDescriptor $item): string
    {
        if (is_string($item->contentChecksum) && trim($item->contentChecksum) !== '') {
            return trim($item->contentChecksum);
        }

        $version = $item->externalVersion ?? ($item->modifiedAt?->format('U') ?? '1');

        return 'meta:'.hash('sha256', $item->externalFileId.'|'.$version.'|'.$item->byteSize);
    }
}
