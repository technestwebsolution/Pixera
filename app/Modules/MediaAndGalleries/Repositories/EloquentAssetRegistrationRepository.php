<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Repositories;

use App\Modules\MediaAndGalleries\Contracts\AssetRegistrationRepository;
use App\Modules\MediaAndGalleries\Exceptions\MediaAccessException;
use App\Modules\MediaAndGalleries\Models\Gallery;
use App\Modules\MediaAndGalleries\Models\GalleryAsset;
use App\Modules\MediaAndGalleries\Models\MediaUploadIntent;
use App\Modules\MediaAndGalleries\Models\StorageObject;
use App\Modules\MediaAndGalleries\Models\StorageObjectVersion;
use App\Modules\MediaAndGalleries\Services\PrivateMediaValidator;
use App\Modules\MediaAndGalleries\Support\MediaDatabase as DB;
use DateTimeImmutable;
use Illuminate\Database\QueryException;

final class EloquentAssetRegistrationRepository implements AssetRegistrationRepository
{
    public function __construct(
        private readonly PrivateMediaValidator $mediaValidator,
    ) {}

    public function registerExternalAsset(
        string $agencyId,
        string $galleryId,
        string $storageConnectionId,
        string $sourceKind,
        string $externalFileId,
        string $originalFilename,
        string $mimeType,
        int $byteSize,
        string $contentChecksum,
        ?int $width = null,
        ?int $height = null,
        ?string $externalRevisionId = null,
        ?string $privateStoragePath = null,
        string $publicationStatus = 'published',
        ?string $externalParentFolderId = null,
    ): GalleryAsset {
        return DB::transaction(function () use (
            $agencyId,
            $galleryId,
            $storageConnectionId,
            $sourceKind,
            $externalFileId,
            $originalFilename,
            $mimeType,
            $byteSize,
            $contentChecksum,
            $width,
            $height,
            $externalRevisionId,
            $privateStoragePath,
            $publicationStatus,
            $externalParentFolderId,
        ): GalleryAsset {
            $gallery = $this->requireGallery($agencyId, $galleryId);

            $object = StorageObject::query()
                ->where('agency_id', $agencyId)
                ->where('storage_connection_id', $storageConnectionId)
                ->where('external_file_id', $externalFileId)
                ->first();

            if ($object === null) {
                try {
                    $object = DB::transaction(fn (): StorageObject => $this->createObjectWithInitialVersion(
                        agencyId: $agencyId,
                        storageConnectionId: $storageConnectionId,
                        sourceKind: $sourceKind,
                        externalFileId: $externalFileId,
                        externalParentFolderId: $externalParentFolderId,
                        originalFilename: $originalFilename,
                        mimeType: $mimeType,
                        byteSize: $byteSize,
                        contentChecksum: $contentChecksum,
                        width: $width,
                        height: $height,
                        externalRevisionId: $externalRevisionId,
                        privateStoragePath: $privateStoragePath,
                    ));
                } catch (QueryException) {
                    $object = StorageObject::query()
                        ->where('agency_id', $agencyId)
                        ->where('storage_connection_id', $storageConnectionId)
                        ->where('external_file_id', $externalFileId)
                        ->firstOrFail();
                    $object = $this->syncObjectVersion(
                        object: $object,
                        originalFilename: $originalFilename,
                        mimeType: $mimeType,
                        byteSize: $byteSize,
                        contentChecksum: $contentChecksum,
                        width: $width,
                        height: $height,
                        externalRevisionId: $externalRevisionId,
                        privateStoragePath: $privateStoragePath,
                        externalParentFolderId: $externalParentFolderId,
                    );
                }
            } else {
                $object = $this->syncObjectVersion(
                    object: $object,
                    originalFilename: $originalFilename,
                    mimeType: $mimeType,
                    byteSize: $byteSize,
                    contentChecksum: $contentChecksum,
                    width: $width,
                    height: $height,
                    externalRevisionId: $externalRevisionId,
                    privateStoragePath: $privateStoragePath,
                    externalParentFolderId: $externalParentFolderId,
                );
            }

            return $this->upsertGalleryAsset(
                agencyId: $agencyId,
                galleryId: (string) $gallery->id,
                object: $object,
                sourceKind: $sourceKind,
                publicationStatus: $publicationStatus,
            );
        });
    }

    public function createOrReuseUploadIntent(
        string $agencyId,
        string $galleryId,
        string $idempotencyKey,
        string $originalFilename,
        string $mimeType,
        int $expectedByteSize,
        string $expectedChecksum,
        ?int $initiatedByUserId = null,
        ?DateTimeImmutable $expiresAt = null,
    ): MediaUploadIntent {
        $this->requireGallery($agencyId, $galleryId);

        $existing = MediaUploadIntent::query()
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $galleryId)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        try {
            return DB::transaction(static fn (): MediaUploadIntent => MediaUploadIntent::query()->create([
                'agency_id' => $agencyId,
                'gallery_id' => $galleryId,
                'idempotency_key' => $idempotencyKey,
                'original_filename' => $originalFilename,
                'mime_type' => $mimeType,
                'expected_byte_size' => $expectedByteSize,
                'expected_checksum' => $expectedChecksum,
                'status' => 'pending',
                'initiated_by_user_id' => $initiatedByUserId,
                'expires_at' => $expiresAt ?? now()->addHour(),
            ]));
        } catch (QueryException) {
            return MediaUploadIntent::query()
                ->where('agency_id', $agencyId)
                ->where('gallery_id', $galleryId)
                ->where('idempotency_key', $idempotencyKey)
                ->firstOrFail();
        }
    }

    public function finalizeDirectUpload(
        string $agencyId,
        string $galleryId,
        string $uploadIntentId,
        string $disk,
        string $relativePath,
        string $publicationStatus = 'published',
    ): GalleryAsset {
        $validated = $this->mediaValidator->validateImageFile($disk, $relativePath);
        $fullPath = $this->mediaValidator->resolveContainedPath($disk, $relativePath);
        $actualChecksum = hash_file('sha256', $fullPath);
        if ($actualChecksum === false) {
            throw new MediaAccessException('Failed to compute SHA-256 checksum for uploaded media.');
        }

        return DB::transaction(function () use (
            $agencyId,
            $galleryId,
            $uploadIntentId,
            $relativePath,
            $publicationStatus,
            $validated,
            $actualChecksum,
        ): GalleryAsset {
            $this->requireGallery($agencyId, $galleryId);

            $intent = MediaUploadIntent::query()
                ->where('agency_id', $agencyId)
                ->where('gallery_id', $galleryId)
                ->where('id', $uploadIntentId)
                ->first();

            if ($intent === null) {
                throw new MediaAccessException('Upload intent was not found for target gallery.');
            }

            if ($intent->status === 'registered' && $intent->gallery_asset_id !== null) {
                return GalleryAsset::query()
                    ->where('agency_id', $agencyId)
                    ->where('gallery_id', $galleryId)
                    ->where('id', $intent->gallery_asset_id)
                    ->firstOrFail();
            }

            if ((int) $intent->expected_byte_size !== $validated['byte_size']) {
                throw new MediaAccessException('Uploaded media size does not match upload intent declaration.');
            }

            if (strtolower((string) $intent->expected_checksum) !== strtolower($actualChecksum)) {
                throw new MediaAccessException('Uploaded media checksum does not match upload intent declaration.');
            }

            $object = $this->createObjectWithInitialVersion(
                agencyId: $agencyId,
                storageConnectionId: null,
                sourceKind: 'direct_upload',
                externalFileId: null,
                externalParentFolderId: null,
                originalFilename: (string) $intent->original_filename,
                mimeType: $validated['mime_type'],
                byteSize: $validated['byte_size'],
                contentChecksum: $actualChecksum,
                width: $validated['width'],
                height: $validated['height'],
                externalRevisionId: null,
                privateStoragePath: $relativePath,
            );

            $asset = $this->upsertGalleryAsset(
                agencyId: $agencyId,
                galleryId: $galleryId,
                object: $object,
                sourceKind: 'direct_upload',
                publicationStatus: $publicationStatus,
            );

            $intent->forceFill([
                'status' => 'registered',
                'storage_object_id' => $object->id,
                'gallery_asset_id' => $asset->id,
            ])->save();

            return $asset;
        });
    }

    private function requireGallery(string $agencyId, string $galleryId): Gallery
    {
        $gallery = Gallery::query()
            ->where('agency_id', $agencyId)
            ->where('id', $galleryId)
            ->first();

        if ($gallery === null) {
            throw new MediaAccessException('Gallery does not exist within agency.');
        }

        return $gallery;
    }

    private function createObjectWithInitialVersion(
        string $agencyId,
        ?string $storageConnectionId,
        string $sourceKind,
        ?string $externalFileId,
        ?string $externalParentFolderId,
        string $originalFilename,
        string $mimeType,
        int $byteSize,
        string $contentChecksum,
        ?int $width,
        ?int $height,
        ?string $externalRevisionId,
        ?string $privateStoragePath,
    ): StorageObject {
        $object = StorageObject::query()->create([
            'agency_id' => $agencyId,
            'storage_connection_id' => $storageConnectionId,
            'source_kind' => $sourceKind,
            'external_file_id' => $externalFileId,
            'external_parent_folder_id' => $externalParentFolderId,
            'current_version' => 1,
            'original_filename' => $originalFilename,
            'mime_type' => $mimeType,
            'byte_size' => $byteSize,
            'width' => $width,
            'height' => $height,
            'content_checksum' => $contentChecksum,
            'private_storage_path' => $privateStoragePath,
            'status' => 'active',
        ]);

        StorageObjectVersion::query()->create([
            'agency_id' => $agencyId,
            'storage_object_id' => $object->id,
            'version_number' => 1,
            'content_checksum' => $contentChecksum,
            'mime_type' => $mimeType,
            'byte_size' => $byteSize,
            'width' => $width,
            'height' => $height,
            'external_revision_id' => $externalRevisionId,
            'private_storage_path' => $privateStoragePath,
            'created_at' => now(),
        ]);

        return $object;
    }

    private function syncObjectVersion(
        StorageObject $object,
        string $originalFilename,
        string $mimeType,
        int $byteSize,
        string $contentChecksum,
        ?int $width,
        ?int $height,
        ?string $externalRevisionId,
        ?string $privateStoragePath,
        ?string $externalParentFolderId,
    ): StorageObject {
        $parentChanged = $externalParentFolderId !== null && $object->external_parent_folder_id !== $externalParentFolderId;
        $nameChanged = $object->original_filename !== $originalFilename;
        $statusChanged = $object->status !== 'active';

        if ((string) $object->content_checksum === $contentChecksum) {
            if ($parentChanged || $nameChanged || $statusChanged) {
                $object->forceFill([
                    'original_filename' => $originalFilename,
                    'external_parent_folder_id' => $externalParentFolderId ?? $object->external_parent_folder_id,
                    'status' => 'active',
                ])->save();
            }

            return $object;
        }

        $nextVersion = ((int) $object->current_version) + 1;

        StorageObjectVersion::query()->create([
            'agency_id' => $object->agency_id,
            'storage_object_id' => $object->id,
            'version_number' => $nextVersion,
            'content_checksum' => $contentChecksum,
            'mime_type' => $mimeType,
            'byte_size' => $byteSize,
            'width' => $width,
            'height' => $height,
            'external_revision_id' => $externalRevisionId,
            'private_storage_path' => $privateStoragePath,
            'created_at' => now(),
        ]);

        $object->forceFill([
            'current_version' => $nextVersion,
            'original_filename' => $originalFilename,
            'external_parent_folder_id' => $externalParentFolderId ?? $object->external_parent_folder_id,
            'mime_type' => $mimeType,
            'byte_size' => $byteSize,
            'width' => $width,
            'height' => $height,
            'content_checksum' => $contentChecksum,
            'private_storage_path' => $privateStoragePath ?? $object->private_storage_path,
            'status' => 'active',
        ])->save();

        return $object;
    }

    private function upsertGalleryAsset(
        string $agencyId,
        string $galleryId,
        StorageObject $object,
        string $sourceKind,
        string $publicationStatus,
    ): GalleryAsset {
        $existing = GalleryAsset::query()
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $galleryId)
            ->where('storage_object_id', $object->id)
            ->first();

        $now = now();
        $intentionalDefault = in_array($publicationStatus, ['draft', 'published', 'hidden'], true)
            ? $publicationStatus
            : 'published';

        if ($existing !== null) {
            $currentStatus = (string) $existing->publication_status;
            $restoredStatus = $currentStatus === 'unavailable'
                ? ((string) ($existing->last_intentional_publication_status ?? $intentionalDefault))
                : $currentStatus;

            $preservedIntentional = in_array($restoredStatus, ['draft', 'published', 'hidden'], true)
                ? $restoredStatus
                : $existing->last_intentional_publication_status;

            $existing->forceFill([
                'current_version' => (int) $object->current_version,
                'publication_status' => $restoredStatus,
                'last_intentional_publication_status' => $preservedIntentional,
                'published_at' => $existing->published_at ?? ($restoredStatus === 'published' ? $now : null),
                'last_synced_at' => $now,
            ])->save();

            return $existing;
        }

        return GalleryAsset::query()->create([
            'agency_id' => $agencyId,
            'gallery_id' => $galleryId,
            'storage_object_id' => $object->id,
            'current_version' => (int) $object->current_version,
            'source_kind' => $sourceKind,
            'publication_status' => $intentionalDefault,
            'last_intentional_publication_status' => $intentionalDefault,
            'sort_order' => 0,
            'published_at' => $intentionalDefault === 'published' ? $now : null,
            'last_synced_at' => $now,
        ]);
    }
}
