<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Contracts;

use App\Modules\MediaAndGalleries\DTOs\StorageCapabilities;
use App\Modules\MediaAndGalleries\DTOs\StorageChangeBatch;
use App\Modules\MediaAndGalleries\DTOs\StorageItemDescriptor;
use App\Modules\MediaAndGalleries\Enums\StorageProviderType;

interface MediaStorageProvider
{
    public function provider(): StorageProviderType;

    public function capabilities(): StorageCapabilities;

    public function verifyConnection(string $agencyId, string $connectionId): bool;

    public function ensureFolder(string $agencyId, string $connectionId, string $folderName, ?string $parentFolderId = null): StorageItemDescriptor;

    /** @return array{items: list<StorageItemDescriptor>, nextCursor: ?string} */
    public function listFolderItems(string $agencyId, string $connectionId, string $folderId, ?string $cursor = null, int $pageSize = 100): array;

    public function getFileMetadata(string $agencyId, string $connectionId, string $externalFileId): StorageItemDescriptor;

    public function getInitialSyncCursor(string $agencyId, string $connectionId): string;

    public function listChanges(string $agencyId, string $connectionId, ?string $cursor = null, int $pageSize = 100): StorageChangeBatch;

    public function downloadToPrivateTemp(string $agencyId, string $connectionId, string $externalFileId, string $destinationPath): StorageItemDescriptor;

    public function uploadFile(string $agencyId, string $connectionId, string $folderId, string $sourcePath, string $filename, string $mimeType): StorageItemDescriptor;

    public function revokeConnection(string $agencyId, string $connectionId): void;
}
