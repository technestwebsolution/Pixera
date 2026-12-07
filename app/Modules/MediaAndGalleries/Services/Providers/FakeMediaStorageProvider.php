<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Services\Providers;

use App\Modules\MediaAndGalleries\Contracts\MediaStorageProvider;
use App\Modules\MediaAndGalleries\DTOs\StorageCapabilities;
use App\Modules\MediaAndGalleries\DTOs\StorageChangeBatch;
use App\Modules\MediaAndGalleries\DTOs\StorageItemDescriptor;
use App\Modules\MediaAndGalleries\Enums\StorageProviderType;
use DateTimeImmutable;
use RuntimeException;

/** In-memory storage fake for automated tests and authorized local demos; deterministic change log cursor behavior. */
final class FakeMediaStorageProvider implements MediaStorageProvider
{
    /** @var array<string, array<string, StorageItemDescriptor>> */
    private array $items = [];

    /** @var array<string, list<StorageItemDescriptor>> */
    private array $changeLog = [];

    /** @var array<string, string> */
    private array $fileContents = [];

    /** @var array<string, bool> */
    private array $activeConnections = [];

    /** @var list<string> */
    public array $revokedConnections = [];

    public function seedConnection(string $agencyId, string $connectionId, bool $active = true): void
    {
        $this->activeConnections[$this->connectionKey($agencyId, $connectionId)] = $active;
    }

    public function seedItem(string $agencyId, string $connectionId, StorageItemDescriptor $item, string $bytes = 'synthetic-image-bytes'): void
    {
        $key = $this->connectionKey($agencyId, $connectionId);
        $this->items[$key][$item->externalFileId] = $item;
        $this->changeLog[$key][] = $item;
        $this->fileContents[$key.'|'.$item->externalFileId] = $bytes;
    }

    public function provider(): StorageProviderType
    {
        return StorageProviderType::Fake;
    }

    public function capabilities(): StorageCapabilities
    {
        return new StorageCapabilities(
            supportsAutoFolderSync: true,
            supportsPushNotifications: false,
            supportsResumableUpload: true,
            supportsFolderCreation: true,
            supportsContentChecksum: true,
        );
    }

    public function verifyConnection(string $agencyId, string $connectionId): bool
    {
        return $this->activeConnections[$this->connectionKey($agencyId, $connectionId)] ?? false;
    }

    public function ensureFolder(string $agencyId, string $connectionId, string $folderName, ?string $parentFolderId = null): StorageItemDescriptor
    {
        $this->assertConnected($agencyId, $connectionId);
        $key = $this->connectionKey($agencyId, $connectionId);

        foreach ($this->items[$key] ?? [] as $existing) {
            if ($existing->isFolder && $existing->name === $folderName && $existing->parentFolderId === $parentFolderId) {
                return $existing;
            }
        }

        $folder = new StorageItemDescriptor(
            externalFileId: 'fake-folder-'.substr(sha1($key.'|'.($parentFolderId ?? 'root').'|'.$folderName), 0, 16),
            parentFolderId: $parentFolderId,
            name: $folderName,
            mimeType: 'application/vnd.google-apps.folder',
            byteSize: 0,
            isFolder: true,
            modifiedAt: new DateTimeImmutable,
        );
        $this->items[$key][$folder->externalFileId] = $folder;
        $this->changeLog[$key][] = $folder;

        return $folder;
    }

    public function listFolderItems(string $agencyId, string $connectionId, string $folderId, ?string $cursor = null, int $pageSize = 100): array
    {
        $this->assertConnected($agencyId, $connectionId);
        $key = $this->connectionKey($agencyId, $connectionId);
        $matching = array_values(array_filter(
            $this->items[$key] ?? [],
            static fn (StorageItemDescriptor $item): bool => $item->parentFolderId === $folderId && ! $item->isTrashed && ! $item->accessRevoked,
        ));
        $offset = $cursor !== null ? max(0, (int) $cursor) : 0;
        $slice = array_slice($matching, $offset, $pageSize);
        $nextOffset = $offset + count($slice);

        return [
            'items' => $slice,
            'nextCursor' => $nextOffset < count($matching) ? (string) $nextOffset : null,
        ];
    }

    public function getFileMetadata(string $agencyId, string $connectionId, string $externalFileId): StorageItemDescriptor
    {
        $this->assertConnected($agencyId, $connectionId);
        $key = $this->connectionKey($agencyId, $connectionId);
        if (! isset($this->items[$key][$externalFileId])) {
            throw new RuntimeException('Storage item not found for agency connection.');
        }

        $item = $this->items[$key][$externalFileId];
        if ($item->accessRevoked) {
            throw new RuntimeException('Access to storage item has been revoked.');
        }

        return $item;
    }

    public function getInitialSyncCursor(string $agencyId, string $connectionId): string
    {
        $this->assertConnected($agencyId, $connectionId);
        $key = $this->connectionKey($agencyId, $connectionId);

        return (string) count($this->changeLog[$key] ?? []);
    }

    public function listChanges(string $agencyId, string $connectionId, ?string $cursor = null, int $pageSize = 100): StorageChangeBatch
    {
        $this->assertConnected($agencyId, $connectionId);
        $key = $this->connectionKey($agencyId, $connectionId);
        $log = $this->changeLog[$key] ?? [];
        $offset = $cursor !== null ? max(0, (int) $cursor) : 0;
        $slice = array_slice($log, $offset, $pageSize);
        $next = $offset + count($slice);

        $activeItems = [];
        $removedIds = [];
        foreach ($slice as $item) {
            if ($item->isTrashed || $item->accessRevoked) {
                $removedIds[] = $item->externalFileId;
            } else {
                $activeItems[] = $item;
            }
        }

        return new StorageChangeBatch(
            items: $activeItems,
            removedFileIds: $removedIds,
            nextCursor: (string) $next,
            hasMore: $next < count($log),
        );
    }

    public function downloadToPrivateTemp(string $agencyId, string $connectionId, string $externalFileId, string $destinationPath): StorageItemDescriptor
    {
        $item = $this->getFileMetadata($agencyId, $connectionId, $externalFileId);
        if ($item->isTrashed) {
            throw new RuntimeException('Cannot download trashed storage item.');
        }
        $bytes = $this->fileContents[$this->connectionKey($agencyId, $connectionId).'|'.$externalFileId] ?? '';
        if (file_put_contents($destinationPath, $bytes) === false) {
            throw new RuntimeException('Failed writing private temp file.');
        }

        return $item;
    }

    public function uploadFile(string $agencyId, string $connectionId, string $folderId, string $sourcePath, string $filename, string $mimeType): StorageItemDescriptor
    {
        $this->assertConnected($agencyId, $connectionId);
        $bytes = file_get_contents($sourcePath);
        if ($bytes === false) {
            throw new RuntimeException('Cannot read source file for upload.');
        }

        $fileId = 'fake-file-'.substr(sha1($agencyId.'|'.$folderId.'|'.$filename.'|'.strlen($bytes)), 0, 16);
        $item = new StorageItemDescriptor(
            externalFileId: $fileId,
            parentFolderId: $folderId,
            name: $filename,
            mimeType: $mimeType,
            byteSize: strlen($bytes),
            isFolder: false,
            contentChecksum: hash('sha256', $bytes),
            externalVersion: '1',
            modifiedAt: new DateTimeImmutable,
        );
        $this->seedItem($agencyId, $connectionId, $item, $bytes);

        return $item;
    }

    public function revokeConnection(string $agencyId, string $connectionId): void
    {
        $key = $this->connectionKey($agencyId, $connectionId);
        $this->activeConnections[$key] = false;
        $this->revokedConnections[] = $key;
    }

    private function assertConnected(string $agencyId, string $connectionId): void
    {
        if (! $this->verifyConnection($agencyId, $connectionId)) {
            throw new RuntimeException('Storage connection is inactive or unauthorized.');
        }
    }

    private function connectionKey(string $agencyId, string $connectionId): string
    {
        return $agencyId.'|'.$connectionId;
    }
}
