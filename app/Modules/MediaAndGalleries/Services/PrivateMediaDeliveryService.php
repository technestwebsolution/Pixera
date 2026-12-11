<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Services;

use App\Modules\FaceRecognition\Contracts\PersonalizedMatchAuthorizer;
use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;
use App\Modules\MediaAndGalleries\Contracts\AuthorizedAssetSource;
use App\Modules\MediaAndGalleries\Contracts\GalleryAccess;
use App\Modules\MediaAndGalleries\Contracts\MediaStorageProvider;
use App\Modules\MediaAndGalleries\DTOs\GalleryAccessContext;
use App\Modules\MediaAndGalleries\DTOs\PrivateAssetHandle;
use App\Modules\MediaAndGalleries\Enums\GalleryAccessMode;
use App\Modules\MediaAndGalleries\Exceptions\MediaAccessException;
use App\Modules\MediaAndGalleries\Models\AgencyStorageConnection;
use App\Modules\MediaAndGalleries\Models\Gallery;
use App\Modules\MediaAndGalleries\Models\GalleryAsset;
use App\Modules\MediaAndGalleries\Models\StorageObject;
use App\Modules\MediaAndGalleries\Models\StorageObjectVersion;
use App\Modules\MediaAndGalleries\Services\Providers\GoogleDriveAdapter;
use App\Modules\MediaAndGalleries\Support\MediaDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class PrivateMediaDeliveryService
{
    public function __construct(
        private readonly GalleryAccess $galleryAccess,
        private readonly AuthorizedAssetSource $assetSource,
        private readonly ?MediaStorageProvider $storageProvider,
        private readonly PrivateMediaValidator $mediaValidator,
        private readonly ?PrivateThumbnailService $thumbnails = null,
    ) {}

    public function openAuthorizedDelivery(
        GalleryAccessContext $context,
        string $assetId,
        int $expectedVersion,
        bool $asDownload = true,
        ?string $searchSessionId = null,
    ): PrivateAssetHandle {
        unset($asDownload);
        $this->galleryAccess->assertSubjectEligible($context);

        if (! $context->downloadAllowed) {
            throw new MediaAccessException('Original full-resolution file delivery requires download permission on this grant.');
        }

        if ($context->watermarkRequired) {
            throw new MediaAccessException('Watermarked original media rendering is required by this grant and is not yet available.');
        }

        if ($context->accessMode === GalleryAccessMode::Personalized) {
            $this->assertPersonalizedMatchEligible($context, $searchSessionId, $assetId, $expectedVersion);
        }

        $authorized = $this->assetSource->filterAuthorizedPublishedAssets($context, [$assetId]);
        if ($authorized === []) {
            throw new MediaAccessException('Requested media asset is not published or authorized for this gallery.');
        }

        $asset = GalleryAsset::query()
            ->where('agency_id', $context->agencyId)
            ->where('gallery_id', $context->galleryId)
            ->where('id', $assetId)
            ->where('publication_status', 'published')
            ->with('storageObject')
            ->first();

        if ($asset === null || $asset->current_version !== $expectedVersion) {
            throw new MediaAccessException('Requested media asset version is no longer current.');
        }

        $object = $asset->storageObject;
        if (! $object instanceof StorageObject || $object->agency_id !== $context->agencyId || $object->status !== 'active') {
            throw new MediaAccessException('Media storage object is inactive or unavailable.');
        }

        $version = StorageObjectVersion::query()
            ->where('agency_id', $context->agencyId)
            ->where('storage_object_id', $object->id)
            ->where('version_number', $expectedVersion)
            ->first();

        if ($version === null) {
            throw new MediaAccessException('Requested media version metadata is unavailable.');
        }

        $capturedConnGen = null;
        if ($object->storage_connection_id !== null) {
            $activeConnection = AgencyStorageConnection::query()
                ->where('agency_id', $context->agencyId)
                ->where('id', $object->storage_connection_id)
                ->where('status', 'active')
                ->first();

            if ($activeConnection === null) {
                throw new MediaAccessException('Agency storage authorization has been revoked; media delivery is blocked.');
            }
            $capturedConnGen = (int) $activeConnection->lifecycle_generation;
        }

        if (is_string($version->private_storage_path) && trim($version->private_storage_path) !== '') {
            return $this->assetSource->openPrivateStream($context->agencyId, $context->galleryId, $asset->id, $expectedVersion);
        }

        if ($object->storage_connection_id === null || $object->external_file_id === null) {
            throw new MediaAccessException('Media asset has neither a local private file nor an active remote source.');
        }

        $disk = (string) config('media.storage.private_disk', 'local');
        $tempRelPath = MediaDatabase::tempDirectory().'/delivery-'.Str::uuid().'.bin';
        $root = Storage::disk($disk)->path('');
        if (! is_dir($root)) {
            @mkdir($root, 0750, true);
        }
        $canonicalRoot = realpath($root);
        if ($canonicalRoot === false) {
            throw new MediaAccessException('Private storage root could not be resolved.');
        }

        $destinationPath = $canonicalRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $tempRelPath);

        $provider = $this->storageProvider ?? app(MediaStorageProvider::class);

        if ($provider instanceof GoogleDriveAdapter) {
            $provider->downloadBoundedToPrivateTemp(
                agencyId: $context->agencyId,
                connectionId: (string) $object->storage_connection_id,
                externalFileId: (string) $object->external_file_id,
                destinationPath: $destinationPath,
                maxBytes: (int) config('media.storage.max_upload_bytes', 26214400),
                expectedConnectionGeneration: $capturedConnGen,
                expectedChecksum: (string) $version->content_checksum,
            );
        } else {
            $provider->downloadToPrivateTemp(
                agencyId: $context->agencyId,
                connectionId: (string) $object->storage_connection_id,
                externalFileId: (string) $object->external_file_id,
                destinationPath: $destinationPath,
            );
        }

        try {
            $validated = $this->mediaValidator->validateImageFile($disk, $tempRelPath);
            $contained = $this->mediaValidator->resolveContainedPath($disk, $tempRelPath);

            // Revalidate grant, asset version, and connection generation after download completes.
            $this->galleryAccess->assertSubjectEligible($context);
            $freshAsset = GalleryAsset::query()
                ->where('agency_id', $context->agencyId)
                ->where('gallery_id', $context->galleryId)
                ->where('id', $assetId)
                ->where('publication_status', 'published')
                ->where('current_version', $expectedVersion)
                ->first();
            if ($freshAsset === null) {
                throw new MediaAccessException('Requested asset became unavailable during delivery.');
            }
        } catch (\Throwable $e) {
            @unlink($destinationPath);
            throw $e;
        }

        return new PrivateAssetHandle(
            agencyId: $context->agencyId,
            galleryId: $context->galleryId,
            assetId: $asset->id,
            assetVersion: $expectedVersion,
            localPath: $contained,
            mimeType: $validated['mime_type'],
            byteSize: $validated['byte_size'],
            cleanup: static function () use ($contained): void {
                if (is_file($contained)) {
                    @unlink($contained);
                }
            },
        );
    }

    public function openAuthorizedThumbnail(
        GalleryAccessContext $context,
        string $assetId,
        int $expectedVersion,
        string $variantName,
        ?string $searchSessionId = null,
    ): PrivateAssetHandle {
        $this->galleryAccess->assertSubjectEligible($context);

        if ($context->watermarkRequired) {
            throw new MediaAccessException('Watermarked derivative rendering is required by this grant and is not yet available.');
        }

        if ($context->accessMode === GalleryAccessMode::Personalized) {
            $this->assertPersonalizedMatchEligible($context, $searchSessionId, $assetId, $expectedVersion);
        }

        $authorized = $this->assetSource->filterAuthorizedPublishedAssets($context, [$assetId]);
        if ($authorized === []) {
            throw new MediaAccessException('Requested media thumbnail is not published or authorized for this gallery.');
        }

        $asset = GalleryAsset::query()
            ->where('agency_id', $context->agencyId)
            ->where('gallery_id', $context->galleryId)
            ->where('id', $assetId)
            ->where('publication_status', 'published')
            ->with('storageObject')
            ->first();

        if ($asset === null || (int) $asset->current_version !== $expectedVersion) {
            throw new MediaAccessException('Requested thumbnail asset version is no longer current.');
        }

        $object = $asset->storageObject;
        if (! $object instanceof StorageObject || $object->agency_id !== $context->agencyId || $object->status !== 'active') {
            throw new MediaAccessException('Media storage object is inactive or unavailable.');
        }

        if ($object->storage_connection_id !== null) {
            $activeConnection = AgencyStorageConnection::query()
                ->where('agency_id', $context->agencyId)
                ->where('id', $object->storage_connection_id)
                ->where('status', 'active')
                ->exists();

            if (! $activeConnection) {
                throw new MediaAccessException('Agency storage authorization has been revoked; thumbnail delivery is blocked.');
            }
        }

        $thumbnails = $this->thumbnails ?? app(PrivateThumbnailService::class);
        $variant = $thumbnails->getOrGenerateVariant(
            agencyId: $context->agencyId,
            galleryId: $context->galleryId,
            assetId: $assetId,
            expectedVersion: $expectedVersion,
            variantName: $variantName,
        );

        // Final grant revalidation right before returning cached stream handle.
        $this->galleryAccess->assertSubjectEligible($context);
        $contained = $this->mediaValidator->resolveContainedPath((string) $variant->disk, (string) $variant->storage_path);

        return new PrivateAssetHandle(
            agencyId: $context->agencyId,
            galleryId: $context->galleryId,
            assetId: $asset->id,
            assetVersion: $expectedVersion,
            localPath: $contained,
            mimeType: (string) $variant->mime_type,
            byteSize: (int) $variant->byte_size,
        );
    }

    public function openStudioAuthorizedThumbnail(
        string $agencyId,
        string $galleryId,
        string $assetId,
        int $expectedVersion,
        string $variantName,
    ): PrivateAssetHandle {
        $gallery = Gallery::query()
            ->where('agency_id', $agencyId)
            ->where('id', $galleryId)
            ->first();

        if ($gallery === null) {
            throw new MediaAccessException('Gallery does not exist within studio agency.');
        }

        $asset = GalleryAsset::query()
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $galleryId)
            ->where('id', $assetId)
            ->whereIn('publication_status', ['draft', 'published', 'hidden'])
            ->with('storageObject')
            ->first();

        if ($asset === null || (int) $asset->current_version !== $expectedVersion) {
            throw new MediaAccessException('Requested studio thumbnail asset version is missing or stale.');
        }

        $object = $asset->storageObject;
        if (! $object instanceof StorageObject || $object->agency_id !== $agencyId || $object->status !== 'active') {
            throw new MediaAccessException('Storage object is unavailable for studio thumbnail delivery.');
        }

        if ($object->storage_connection_id !== null) {
            $activeConnection = AgencyStorageConnection::query()
                ->where('agency_id', $agencyId)
                ->where('id', $object->storage_connection_id)
                ->where('status', 'active')
                ->exists();

            if (! $activeConnection) {
                throw new MediaAccessException('Google Drive connection is inactive; reconnect to access thumbnails.');
            }
        }

        $thumbnails = $this->thumbnails ?? app(PrivateThumbnailService::class);
        $variant = $thumbnails->getOrGenerateVariant(
            agencyId: $agencyId,
            galleryId: $galleryId,
            assetId: $assetId,
            expectedVersion: $expectedVersion,
            variantName: $variantName,
        );

        $contained = $this->mediaValidator->resolveContainedPath((string) $variant->disk, (string) $variant->storage_path);

        return new PrivateAssetHandle(
            agencyId: $agencyId,
            galleryId: $galleryId,
            assetId: $asset->id,
            assetVersion: $expectedVersion,
            localPath: $contained,
            mimeType: (string) $variant->mime_type,
            byteSize: (int) $variant->byte_size,
        );
    }

    private function assertPersonalizedMatchEligible(GalleryAccessContext $context, ?string $searchSessionId, string $assetId, int $expectedVersion): void
    {
        if ($searchSessionId === null || trim($searchSessionId) === '') {
            throw new MediaAccessException('Personalized biometric delivery requires an explicit search_session_id.');
        }

        try {
            app(PersonalizedMatchAuthorizer::class)->assertAssetAuthorizedForSubject(
                context: $context,
                searchSessionId: $searchSessionId,
                assetId: $assetId,
                expectedVersion: $expectedVersion,
            );
        } catch (BiometricAuthorizationException $e) {
            throw new MediaAccessException($e->getMessage(), 0, $e);
        }
    }
}
