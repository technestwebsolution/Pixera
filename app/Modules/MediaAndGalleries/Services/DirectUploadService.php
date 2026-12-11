<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Services;

use App\Modules\MediaAndGalleries\Contracts\AssetRegistrationRepository;
use App\Modules\MediaAndGalleries\Contracts\MediaStorageProvider;
use App\Modules\MediaAndGalleries\Contracts\StorageConnectionRepository;
use App\Modules\MediaAndGalleries\DTOs\StorageItemDescriptor;
use App\Modules\MediaAndGalleries\Exceptions\MediaAccessException;
use App\Modules\MediaAndGalleries\Exceptions\MediaStorageAuthorizationException;
use App\Modules\MediaAndGalleries\Exceptions\MediaStorageProviderException;
use App\Modules\MediaAndGalleries\Models\Gallery;
use App\Modules\MediaAndGalleries\Models\GalleryAsset;
use App\Modules\MediaAndGalleries\Models\MediaUploadIntent;
use App\Modules\MediaAndGalleries\Models\StorageLinkedFolder;
use App\Modules\MediaAndGalleries\Services\Providers\GoogleDriveAdapter;
use App\Modules\MediaAndGalleries\Support\MediaDatabase;
use DateTimeImmutable;
use Illuminate\Support\Facades\Cache;

final class DirectUploadService
{
    public function __construct(
        private readonly MediaStorageProvider $storageProvider,
        private readonly StorageConnectionRepository $connections,
        private readonly AssetRegistrationRepository $registrations,
        private readonly PrivateMediaValidator $mediaValidator,
        private readonly PhysicalFileCleanupService $cleanupService,
        private readonly ?FaceIndexingIntentPreparer $facePreparer = null,
    ) {}

    public function createDriveUploadIntent(
        string $agencyId,
        string $galleryId,
        string $idempotencyKey,
        string $originalFilename,
        string $mimeType,
        int $expectedByteSize,
        string $expectedChecksum,
        ?int $initiatedByUserId = null,
        ?DateTimeImmutable $expiresAt = null,
        ?string $expectedFolderId = null,
        ?int $expectedConnectionGeneration = null,
        ?int $expectedGalleryGeneration = null,
    ): MediaUploadIntent {
        /** @var list<string> $allowed */
        $allowed = config('media.storage.allowed_mime_types', ['image/jpeg', 'image/png', 'image/webp']);
        $maxBytes = (int) config('media.storage.max_upload_bytes', 26214400);

        if (! in_array($mimeType, $allowed, true)) {
            throw new MediaAccessException('Unsupported upload image MIME type.');
        }

        if ($expectedByteSize <= 0 || $expectedByteSize > $maxBytes) {
            throw new MediaAccessException('Upload byte size exceeds configured Pixera bounds.');
        }

        $connection = $this->connections->findActiveForAgency($agencyId);
        if ($connection === null) {
            throw new MediaStorageAuthorizationException('An active Google Drive connection is required for gallery uploads.', 'connection_inactive', true);
        }

        $gallery = Gallery::query()->where('agency_id', $agencyId)->where('id', $galleryId)->first();
        if ($gallery === null || $gallery->linked_folder_id === null || in_array($gallery->status, ['archived', 'deleted'], true)) {
            throw new MediaAccessException('Gallery must be linked to an authorized Google Drive folder before uploading.');
        }

        $linkedFolder = StorageLinkedFolder::query()
            ->where('agency_id', $agencyId)
            ->where('storage_connection_id', $connection->id)
            ->where('id', $gallery->linked_folder_id)
            ->first();

        if ($linkedFolder === null || ($expectedFolderId !== null && $expectedFolderId !== $linkedFolder->id)
            || ($expectedConnectionGeneration !== null && $expectedConnectionGeneration !== (int) $connection->lifecycle_generation)
            || ($expectedGalleryGeneration !== null && $expectedGalleryGeneration !== (int) $gallery->lifecycle_generation)) {
            throw new MediaAccessException('Linked Google Drive folder could not be verified.');
        }

        if ($this->storageProvider instanceof GoogleDriveAdapter) {
            $metadata = $this->storageProvider->getFileMetadata($agencyId, $connection->id, $linkedFolder->external_folder_id);
            if (! $metadata->isFolder || $metadata->isTrashed || ! $metadata->canAddChildren || $metadata->externalFileId !== $linkedFolder->external_folder_id) {
                throw new MediaAccessException('Google Drive does not allow uploads to this folder. Select a writable folder.');
            }
        }

        $intent = $this->registrations->createOrReuseUploadIntent(
            agencyId: $agencyId,
            galleryId: $galleryId,
            idempotencyKey: $idempotencyKey,
            originalFilename: $originalFilename,
            mimeType: $mimeType,
            expectedByteSize: $expectedByteSize,
            expectedChecksum: $expectedChecksum,
            initiatedByUserId: $initiatedByUserId,
            expiresAt: $expiresAt,
        );

        if ($intent->expected_checksum !== $expectedChecksum || $intent->expected_byte_size !== $expectedByteSize
            || $intent->mime_type !== $mimeType || $intent->original_filename !== $originalFilename
            || ($intent->storage_connection_id !== null && ($intent->storage_connection_id !== $connection->id
                || $intent->connection_generation !== (int) $connection->lifecycle_generation || $intent->target_folder_id !== $linkedFolder->external_folder_id))) {
            throw new MediaAccessException('This upload was prepared for a different file or destination.');
        }

        if ($intent->status === 'registered') {
            return $intent;
        }

        if ($intent->encrypted_upload_session_uri === null && $this->storageProvider instanceof GoogleDriveAdapter) {
            $sessionUri = $this->storageProvider->initiateResumableUpload(
                agencyId: $agencyId,
                connectionId: $connection->id,
                folderId: $linkedFolder->external_folder_id,
                filename: $originalFilename,
                mimeType: $mimeType,
                totalBytes: $expectedByteSize,
                uploadIntentId: (string) $intent->id,
                expectedChecksum: $expectedChecksum,
            );

            $intent->forceFill([
                'storage_connection_id' => $connection->id,
                'connection_generation' => (int) $connection->lifecycle_generation,
                'target_folder_id' => $linkedFolder->external_folder_id,
                'encrypted_upload_session_uri' => $sessionUri,
            ])->save();
        } else {
            $intent->forceFill([
                'storage_connection_id' => $connection->id,
                'connection_generation' => (int) $connection->lifecycle_generation,
                'target_folder_id' => $linkedFolder->external_folder_id,
            ])->save();
        }

        return $intent->fresh();
    }

    public function uploadStagedFileToDrive(
        string $agencyId,
        string $galleryId,
        string $uploadIntentId,
        string $disk,
        string $relativePath,
        string $publicationStatus = 'published',
        ?int $expectedGalleryGeneration = null,
    ): GalleryAsset {
        $validated = $this->mediaValidator->validateImageFile($disk, $relativePath);
        $fullPath = $this->mediaValidator->resolveContainedPath($disk, $relativePath);
        $actualChecksum = hash_file('sha256', $fullPath);
        if ($actualChecksum === false) {
            throw new MediaAccessException('Unable to compute SHA-256 digest of staged upload file.');
        }

        /** @var GalleryAsset $uploadedAsset */
        $uploadedAsset = Cache::lock(MediaDatabase::cacheKey('pixera:gdrive:upload:'.$agencyId.':'.$uploadIntentId), 180)
            ->block(15, function () use ($agencyId, $galleryId, $uploadIntentId, $disk, $relativePath, $publicationStatus, $validated, $fullPath, $actualChecksum, $expectedGalleryGeneration): GalleryAsset {
                $intent = MediaUploadIntent::query()
                    ->where('agency_id', $agencyId)
                    ->where('gallery_id', $galleryId)
                    ->where('id', $uploadIntentId)
                    ->first();

                if ($intent === null) {
                    throw new MediaAccessException('Upload intent was not found for target gallery.');
                }

                $gallery = $this->requireUploadGallery($intent, $expectedGalleryGeneration);
                $galleryGeneration = (int) $gallery->lifecycle_generation;

                if ($intent->status === 'registered' && $intent->gallery_asset_id !== null) {
                    return GalleryAsset::query()
                        ->where('agency_id', $agencyId)
                        ->where('gallery_id', $galleryId)
                        ->where('id', $intent->gallery_asset_id)
                        ->firstOrFail();
                }

                if (in_array($intent->status, ['expired', 'abandoned', 'failed'], true)
                    || ($intent->expires_at !== null && $intent->expires_at->lessThanOrEqualTo(now()))) {
                    $intent->forceFill(['status' => 'expired'])->save();
                    throw new MediaAccessException('Upload intent has expired or is no longer usable.');
                }

                if ($intent->expected_byte_size !== $validated['byte_size']) {
                    throw new MediaAccessException('Staged upload size does not match upload intent declaration.');
                }

                if (strtolower($intent->expected_checksum) !== strtolower($actualChecksum)) {
                    throw new MediaAccessException('Staged upload checksum does not match upload intent declaration.');
                }

                $connectionId = (string) ($intent->storage_connection_id ?? '');
                $folderId = (string) ($intent->target_folder_id ?? '');
                if ($connectionId === '' || $folderId === '') {
                    throw new MediaAccessException('Upload intent is missing active storage destination metadata.');
                }

                $activeConn = $this->connections->findActiveForAgency($agencyId);
                if ($activeConn === null
                    || $activeConn->id !== $connectionId
                    || ($intent->connection_generation !== null && (int) $activeConn->lifecycle_generation !== (int) $intent->connection_generation)) {
                    throw new MediaStorageAuthorizationException('Google Drive connection changed or was revoked before upload.', 'connection_superseded', true);
                }

                $capturedGeneration = (int) $activeConn->lifecycle_generation;
                $canReplaceExpiredSession = $intent->status === 'pending' && $intent->uploaded_bytes === 0;

                $intent->forceFill([
                    'status' => 'uploading',
                    'connection_generation' => $capturedGeneration,
                    'temp_disk' => $disk,
                    'temp_storage_path' => $relativePath,
                    'cleanup_status' => 'not_needed',
                ])->save();

                $completedItem = $this->executeResumableTransfer(
                    $agencyId, $connectionId, $capturedGeneration, $folderId, $intent, $fullPath, $validated, $galleryGeneration, $canReplaceExpiredSession,
                );

                $this->assertConnectionGenerationUnchanged($agencyId, $connectionId, $capturedGeneration);
                $this->requireUploadGallery($intent, $galleryGeneration);

                if ($completedItem->byteSize > 0 && $completedItem->byteSize !== $validated['byte_size']) {
                    throw new MediaAccessException('Completed Google Drive upload byte count does not match uploaded file.');
                }

                $providerChecksum = is_string($completedItem->contentChecksum) && trim($completedItem->contentChecksum) !== ''
                    ? $completedItem->contentChecksum
                    : 'sha256:'.strtolower($actualChecksum);

                if (str_starts_with($providerChecksum, 'sha256:')) {
                    $remoteSha = substr($providerChecksum, 7);
                    if ($remoteSha !== '' && strtolower($remoteSha) !== strtolower($actualChecksum)) {
                        throw new MediaAccessException('Google Drive returned an unexpected SHA-256 digest for completed upload.');
                    }
                }

                $asset = $this->registrations->registerExternalAsset(
                    agencyId: $agencyId,
                    galleryId: $galleryId,
                    storageConnectionId: $connectionId,
                    sourceKind: $this->storageProvider->provider()->value,
                    externalFileId: $completedItem->externalFileId,
                    originalFilename: $intent->original_filename,
                    mimeType: $validated['mime_type'],
                    byteSize: $validated['byte_size'],
                    contentChecksum: $providerChecksum,
                    width: $validated['width'],
                    height: $validated['height'],
                    externalRevisionId: $completedItem->externalVersion,
                    privateStoragePath: null,
                    publicationStatus: $publicationStatus,
                    externalParentFolderId: $folderId,
                );

                $intent->forceFill([
                    'status' => 'registered',
                    'uploaded_bytes' => $validated['byte_size'],
                    'external_file_id' => $completedItem->externalFileId,
                    'storage_object_id' => $asset->storage_object_id,
                    'gallery_asset_id' => $asset->id,
                    'cleanup_status' => 'deletion_requested',
                ])->save();

                $gallery = Gallery::query()->where('agency_id', $agencyId)->where('id', $galleryId)->first();
                if ($gallery !== null) {
                    $facePreparer = $this->facePreparer ?? app(FaceIndexingIntentPreparer::class);
                    $facePreparer->prepareForAsset(
                        agencyId: $agencyId,
                        gallery: $gallery,
                        asset: $asset,
                        connectionGeneration: $capturedGeneration,
                        reason: 'direct_upload',
                    );
                }

                $this->cleanupService->purgeUploadTempFile($intent);

                return $asset;
            });

        return $uploadedAsset;
    }

    /**
     * @param  array{mime_type: string, byte_size: int, width: int, height: int}  $validated
     */
    private function executeResumableTransfer(
        string $agencyId,
        string $connectionId,
        int $capturedGeneration,
        string $folderId,
        MediaUploadIntent $intent,
        string $fullPath,
        array $validated,
        int $galleryGeneration,
        bool $canReplaceExpiredSession,
    ): StorageItemDescriptor {
        if (! $this->storageProvider instanceof GoogleDriveAdapter) {
            return $this->storageProvider->uploadFile(
                $agencyId,
                $connectionId,
                $folderId,
                $fullPath,
                $intent->original_filename,
                $validated['mime_type'],
            );
        }

        $totalBytes = $validated['byte_size'];
        $chunkSize = max(262144, (int) config('media.google_drive.resumable_chunk_bytes', 262144 * 4));
        $sessionUri = $intent->encrypted_upload_session_uri;
        $offset = max(0, (int) $intent->uploaded_bytes);

        if (is_string($sessionUri) && trim($sessionUri) !== '') {
            $state = $this->storageProvider->queryResumableUploadState($agencyId, $connectionId, $sessionUri, $totalBytes);
            if ($state['completed'] && $state['item'] instanceof StorageItemDescriptor) {
                return $state['item'];
            }
            if ($state['expired']) {
                $recovered = $this->storageProvider->findUploadedFileByIntent($agencyId, $connectionId, $folderId, (string) $intent->id);
                if ($recovered !== null) {
                    return $recovered;
                }
                if (! $canReplaceExpiredSession) {
                    throw new MediaStorageProviderException(
                        'Drive has not confirmed the previous transfer. Retry this upload to check for the existing file.',
                        'upload_completion_unverified',
                        true,
                    );
                }
                $sessionUri = null;
                $offset = 0;
                $intent->forceFill(['encrypted_upload_session_uri' => null, 'uploaded_bytes' => 0])->save();
            } else {
                $offset = $state['uploadedBytes'];
                $intent->forceFill(['uploaded_bytes' => $offset])->save();
            }
        }

        if (! is_string($sessionUri) || trim($sessionUri) === '') {
            $existingRemote = $this->storageProvider->findUploadedFileByIntent($agencyId, $connectionId, $folderId, (string) $intent->id);
            if ($existingRemote !== null) {
                return $existingRemote;
            }

            $sessionUri = $this->storageProvider->initiateResumableUpload(
                agencyId: $agencyId,
                connectionId: $connectionId,
                folderId: $folderId,
                filename: $intent->original_filename,
                mimeType: $validated['mime_type'],
                totalBytes: $totalBytes,
                uploadIntentId: (string) $intent->id,
                expectedChecksum: $intent->expected_checksum,
            );
            $offset = 0;
            $intent->forceFill(['encrypted_upload_session_uri' => $sessionUri, 'uploaded_bytes' => 0])->save();
        }

        while ($offset < $totalBytes) {
            $this->assertConnectionGenerationUnchanged($agencyId, $connectionId, $capturedGeneration);
            $this->requireUploadGallery($intent, $galleryGeneration);

            $remaining = $totalBytes - $offset;
            $length = $remaining > $chunkSize ? $chunkSize : $remaining;

            try {
                $result = $this->storageProvider->uploadChunk(
                    agencyId: $agencyId,
                    connectionId: $connectionId,
                    sessionUri: $sessionUri,
                    sourcePath: $fullPath,
                    offset: $offset,
                    length: $length,
                    totalBytes: $totalBytes,
                    mimeType: $validated['mime_type'],
                );
            } catch (MediaAccessException) {
                // Google returns 404/410 when an upload session expires; recover via remote intent correlation before failing.
                $recovered = $this->storageProvider->findUploadedFileByIntent($agencyId, $connectionId, $folderId, (string) $intent->id);
                if ($recovered !== null) {
                    return $recovered;
                }
                throw new MediaStorageProviderException('Google Drive upload session expired or disappeared before completion.', 'upload_session_expired', true);
            }

            if ($result['completed'] && $result['item'] instanceof StorageItemDescriptor) {
                $intent->forceFill(['uploaded_bytes' => $totalBytes])->save();

                return $result['item'];
            }

            $confirmedOffset = (int) $result['uploadedBytes'];
            if ($confirmedOffset <= $offset) {
                $state = $this->storageProvider->queryResumableUploadState($agencyId, $connectionId, $sessionUri, $totalBytes);
                if ($state['completed'] && $state['item'] instanceof StorageItemDescriptor) {
                    $intent->forceFill(['uploaded_bytes' => $totalBytes])->save();

                    return $state['item'];
                }
                if ($state['expired']) {
                    $recovered = $this->storageProvider->findUploadedFileByIntent($agencyId, $connectionId, $folderId, (string) $intent->id);
                    if ($recovered !== null) {
                        return $recovered;
                    }
                    throw new MediaStorageProviderException('Google Drive upload session expired mid-transfer.', 'upload_session_expired', true);
                }
                if ($state['uploadedBytes'] <= $offset) {
                    throw new MediaStorageProviderException('Google Drive resumable upload made no verified byte progress.', 'upload_no_progress', true);
                }
                $confirmedOffset = $state['uploadedBytes'];
            }

            $offset = $confirmedOffset;
            $intent->forceFill(['uploaded_bytes' => $offset])->save();
        }

        $finalState = $this->storageProvider->queryResumableUploadState($agencyId, $connectionId, $sessionUri, $totalBytes);
        if ($finalState['completed'] && $finalState['item'] instanceof StorageItemDescriptor) {
            return $finalState['item'];
        }

        if (is_string($intent->external_file_id) && trim($intent->external_file_id) !== '') {
            return $this->storageProvider->getFileMetadata($agencyId, $connectionId, trim($intent->external_file_id));
        }

        $recovered = $this->storageProvider->findUploadedFileByIntent($agencyId, $connectionId, $folderId, (string) $intent->id);
        if ($recovered !== null) {
            return $recovered;
        }

        throw new MediaStorageProviderException('Resumable upload reached end without verifiable Drive file metadata.', 'upload_completion_unverified', true);
    }

    private function assertConnectionGenerationUnchanged(string $agencyId, string $connectionId, int $capturedGeneration): void
    {
        $conn = $this->connections->findActiveForAgency($agencyId);
        if ($conn === null || $conn->id !== $connectionId || (int) $conn->lifecycle_generation !== $capturedGeneration) {
            throw new MediaStorageAuthorizationException('Google Drive connection changed or was revoked during upload.', 'connection_superseded', true);
        }
    }

    private function requireUploadGallery(MediaUploadIntent $intent, ?int $expectedGeneration): Gallery
    {
        $gallery = Gallery::query()->where('agency_id', $intent->agency_id)->whereKey($intent->gallery_id)->first();
        if ($gallery === null || in_array($gallery->status, ['archived', 'deleted'], true)
            || ($expectedGeneration !== null && (int) $gallery->lifecycle_generation !== $expectedGeneration)
            || $gallery->storage_connection_id !== $intent->storage_connection_id
            || ! StorageLinkedFolder::query()->where('agency_id', $intent->agency_id)
                ->whereKey($gallery->linked_folder_id)->where('storage_connection_id', $intent->storage_connection_id)
                ->where('external_folder_id', $intent->target_folder_id)->exists()) {
            throw new MediaAccessException('The gallery folder changed or the gallery was archived.');
        }

        return $gallery;
    }
}
