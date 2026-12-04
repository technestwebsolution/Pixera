<?php

declare(strict_types=1);

use App\Modules\MediaAndGalleries\DTOs\StorageItemDescriptor;
use App\Modules\MediaAndGalleries\Enums\StorageProviderType;
use App\Modules\MediaAndGalleries\Services\Providers\FakeMediaStorageProvider;

test('fake media storage isolates connections, supports cursors, repeated notifications, modifications, removals, and revocations', function () {
    $source = tempnam(sys_get_temp_dir(), 'px_src_');
    $dest = tempnam(sys_get_temp_dir(), 'px_dst_');
    file_put_contents($source, 'private-photo-content');

    try {
        $storage = new FakeMediaStorageProvider;
        $storage->seedConnection('ag-1', 'conn-1', true);
        $storage->seedConnection('ag-2', 'conn-1', true);

        expect($storage->provider())->toBe(StorageProviderType::Fake);
        expect($storage->capabilities()->supportsAutoFolderSync)->toBeTrue();
        expect($storage->getInitialSyncCursor('ag-1', 'conn-1'))->toBe('0');

        $folder = $storage->ensureFolder('ag-1', 'conn-1', 'Photos');
        $uploaded = $storage->uploadFile('ag-1', 'conn-1', $folder->externalFileId, $source, 'shot-1.jpg', 'image/jpeg');

        // Repeated change notification at same cursor returns same items deterministically.
        $firstRead = $storage->listChanges('ag-1', 'conn-1', '0');
        $repeatedRead = $storage->listChanges('ag-1', 'conn-1', '0');
        expect($firstRead->items)->toHaveCount(2);
        expect($repeatedRead->nextCursor)->toBe($firstRead->nextCursor);

        // Advancing cursor yields empty when no new changes occurred.
        $emptyNext = $storage->listChanges('ag-1', 'conn-1', $firstRead->nextCursor);
        expect($emptyNext->items)->toBe([])->and($emptyNext->removedFileIds)->toBe([]);

        // Modification, trash removal, and access revocation after cursor appear strictly after that cursor.
        $storage->seedItem('ag-1', 'conn-1', new StorageItemDescriptor($uploaded->externalFileId, $folder->externalFileId, 'shot-1.jpg', 'image/jpeg', 222, false, contentChecksum: 'new-sum', externalVersion: '2'), 'modified-photo-content');
        $storage->seedItem('ag-1', 'conn-1', new StorageItemDescriptor('trashed-1', $folder->externalFileId, 'old.jpg', 'image/jpeg', 120, false, isTrashed: true));
        $storage->seedItem('ag-1', 'conn-1', new StorageItemDescriptor('revoked-1', $folder->externalFileId, 'rev.jpg', 'image/jpeg', 120, false, accessRevoked: true));

        $afterMod = $storage->listChanges('ag-1', 'conn-1', $firstRead->nextCursor);
        expect($afterMod->items)->toHaveCount(1)->and($afterMod->items[0]->externalVersion)->toBe('2');
        expect($afterMod->removedFileIds)->toBe(['trashed-1', 'revoked-1']);
        expect(fn () => $storage->getFileMetadata('ag-1', 'conn-1', 'revoked-1'))->toThrow(RuntimeException::class);

        expect($storage->listChanges('ag-2', 'conn-1')->items)->toBe([]);

        $storage->downloadToPrivateTemp('ag-1', 'conn-1', $uploaded->externalFileId, $dest);
        expect(file_get_contents($dest))->toBe('modified-photo-content');

        $storage->revokeConnection('ag-1', 'conn-1');
        expect($storage->verifyConnection('ag-1', 'conn-1'))->toBeFalse();
        expect(fn () => $storage->listChanges('ag-1', 'conn-1'))->toThrow(RuntimeException::class);
    } finally {
        @unlink($source);
        @unlink($dest);
    }
});
