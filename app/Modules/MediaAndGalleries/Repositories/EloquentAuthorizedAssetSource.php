<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Repositories;

use App\Modules\MediaAndGalleries\Contracts\AuthorizedAssetSource;
use App\Modules\MediaAndGalleries\Contracts\GalleryAccess;
use App\Modules\MediaAndGalleries\DTOs\AuthorizedGalleryAsset;
use App\Modules\MediaAndGalleries\DTOs\AuthorizedGalleryPage;
use App\Modules\MediaAndGalleries\DTOs\GalleryAccessContext;
use App\Modules\MediaAndGalleries\DTOs\IndexableAssetDescriptor;
use App\Modules\MediaAndGalleries\DTOs\PrivateAssetHandle;
use App\Modules\MediaAndGalleries\Exceptions\MediaAccessException;
use App\Modules\MediaAndGalleries\Models\AgencyStorageConnection;
use App\Modules\MediaAndGalleries\Models\GalleryAsset;
use App\Modules\MediaAndGalleries\Models\StorageObject;
use App\Modules\MediaAndGalleries\Models\StorageObjectVersion;
use App\Modules\MediaAndGalleries\Services\PrivateMediaValidator;

final class EloquentAuthorizedAssetSource implements AuthorizedAssetSource
{
    public function __construct(
        private readonly GalleryAccess $galleryAccess,
        private readonly PrivateMediaValidator $mediaValidator,
    ) {}

    public function listIndexableAssets(string $agencyId, string $galleryId, int $offset, int $limit): array
    {
        if ($offset < 0 || $limit < 1 || $limit > 250) {
            throw new MediaAccessException('Invalid asset pagination bounds.');
        }

        $rows = GalleryAsset::query()
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $galleryId)
            ->whereIn('publication_status', ['draft', 'published'])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->offset($offset)
            ->limit($limit)
            ->with('storageObject')
            ->get();

        $descriptors = [];
        foreach ($rows as $asset) {
            $object = $asset->storageObject;
            if (! $object instanceof StorageObject || $object->agency_id !== $agencyId || $object->status !== 'active') {
                continue;
            }

            $version = StorageObjectVersion::query()
                ->where('agency_id', $agencyId)
                ->where('storage_object_id', $object->id)
                ->where('version_number', $asset->current_version)
                ->first();

            if ($version === null) {
                continue;
            }

            $externalRef = $object->external_file_id ?? $object->private_storage_path ?? $object->id;
            $connectionId = $object->storage_connection_id ?? $object->id;

            $descriptors[] = new IndexableAssetDescriptor(
                agencyId: $agencyId,
                galleryId: $galleryId,
                assetId: (string) $asset->id,
                assetVersion: (int) $asset->current_version,
                contentChecksum: (string) $version->content_checksum,
                mimeType: (string) $version->mime_type,
                byteSize: (int) $version->byte_size,
                storageConnectionId: (string) $connectionId,
                externalRef: (string) $externalRef,
            );
        }

        return $descriptors;
    }

    public function openPrivateStream(string $agencyId, string $galleryId, string $assetId, int $assetVersion): PrivateAssetHandle
    {
        $asset = GalleryAsset::query()
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $galleryId)
            ->where('id', $assetId)
            ->where('publication_status', '!=', 'deleted')
            ->first();

        if ($asset === null) {
            throw new MediaAccessException('Authorized asset could not be located in target gallery.');
        }

        if ((int) $asset->current_version !== $assetVersion) {
            throw new MediaAccessException('Requested asset version does not match current gallery asset version.');
        }

        $version = StorageObjectVersion::query()
            ->where('agency_id', $agencyId)
            ->where('storage_object_id', $asset->storage_object_id)
            ->where('version_number', $assetVersion)
            ->first();

        if ($version === null || $version->private_storage_path === null) {
            throw new MediaAccessException('Private media file version is unavailable.');
        }

        $disk = (string) config('media.storage.private_disk', 'local');
        $validated = $this->mediaValidator->validateImageFile($disk, (string) $version->private_storage_path);
        $fullPath = $this->mediaValidator->resolveContainedPath($disk, (string) $version->private_storage_path);

        return new PrivateAssetHandle(
            agencyId: $agencyId,
            galleryId: $galleryId,
            assetId: (string) $asset->id,
            assetVersion: $assetVersion,
            localPath: $fullPath,
            mimeType: $validated['mime_type'],
            byteSize: $validated['byte_size'],
        );
    }

    public function paginatePublishedAssets(GalleryAccessContext $context, int $page = 1, int $perPage = 20): AuthorizedGalleryPage
    {
        if ($page < 1 || $perPage < 1 || $perPage > 50) {
            throw new MediaAccessException('Invalid authorized gallery pagination bounds.');
        }

        $this->galleryAccess->assertSubjectEligible($context);

        $baseQuery = GalleryAsset::query()
            ->where('agency_id', $context->agencyId)
            ->where('gallery_id', $context->galleryId)
            ->where('publication_status', 'published');

        $total = (int) (clone $baseQuery)->count();
        $offset = ($page - 1) * $perPage;

        $rows = (clone $baseQuery)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->offset($offset)
            ->limit($perPage)
            ->with('storageObject')
            ->get();

        $versionsByObjectKey = $this->loadVersionsForAssets($context->agencyId, $rows);

        $items = [];
        foreach ($rows as $asset) {
            $preloadedVersion = $versionsByObjectKey["{$asset->storage_object_id}:{$asset->current_version}"] ?? null;
            $mapped = $this->mapPublishedAsset($context, $asset, $preloadedVersion, true);
            if ($mapped !== null) {
                $items[] = $mapped;
            }
        }

        return new AuthorizedGalleryPage(
            items: $items,
            page: $page,
            perPage: $perPage,
            total: $total,
            hasMore: ($offset + count($items)) < $total,
        );
    }

    public function filterAuthorizedPublishedAssets(GalleryAccessContext $context, array $assetIds): array
    {
        $this->galleryAccess->assertSubjectEligible($context);

        if ($assetIds === []) {
            return [];
        }

        $uniqueIds = array_values(array_unique(array_filter($assetIds, static fn (string $id): bool => trim($id) !== '')));
        if ($uniqueIds === []) {
            return [];
        }

        $rows = GalleryAsset::query()
            ->where('agency_id', $context->agencyId)
            ->where('gallery_id', $context->galleryId)
            ->where('publication_status', 'published')
            ->whereIn('id', $uniqueIds)
            ->with('storageObject')
            ->get()
            ->keyBy('id');

        $versionsByObjectKey = $this->loadVersionsForAssets($context->agencyId, $rows->values());

        $authorized = [];
        foreach ($uniqueIds as $assetId) {
            $asset = $rows->get($assetId);
            if ($asset instanceof GalleryAsset) {
                $preloadedVersion = $versionsByObjectKey["{$asset->storage_object_id}:{$asset->current_version}"] ?? null;
                $mapped = $this->mapPublishedAsset($context, $asset, $preloadedVersion, true);
                if ($mapped !== null) {
                    $authorized[] = $mapped;
                }
            }
        }

        return $authorized;
    }

    public function assertAssetEligibleForBiometricIndexing(
        string $agencyId,
        string $galleryId,
        string $assetId,
        int $assetVersion,
    ): void {
        $asset = GalleryAsset::query()
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $galleryId)
            ->where('id', $assetId)
            ->whereIn('publication_status', ['draft', 'published'])
            ->where('biometric_excluded', false)
            ->with('storageObject')
            ->first();

        if ($asset === null || (int) $asset->current_version !== $assetVersion) {
            throw new MediaAccessException('Asset version is no longer eligible for biometric indexing.');
        }

        $object = $asset->storageObject;
        if (! $object instanceof StorageObject || $object->agency_id !== $agencyId || $object->status !== 'active') {
            throw new MediaAccessException('Storage object is inactive or detached from this agency.');
        }

        if ($object->storage_connection_id !== null) {
            $connectionActive = AgencyStorageConnection::query()
                ->where('agency_id', $agencyId)
                ->where('id', $object->storage_connection_id)
                ->where('status', 'active')
                ->exists();

            if (! $connectionActive) {
                throw new MediaAccessException('Storage connection has been revoked; biometric indexing is blocked.');
            }
        }

        $versionExists = StorageObjectVersion::query()
            ->where('agency_id', $agencyId)
            ->where('storage_object_id', $object->id)
            ->where('version_number', $assetVersion)
            ->exists();

        if (! $versionExists) {
            throw new MediaAccessException('Target storage object version is missing.');
        }
    }

    /**
     * Batch-load active storage object versions keyed by "storage_object_id:version_number".
     *
     * @param  iterable<int|string, GalleryAsset>  $assets
     * @return array<string, StorageObjectVersion>
     */
    private function loadVersionsForAssets(string $agencyId, iterable $assets): array
    {
        $objectIds = [];
        $versionNumbers = [];

        foreach ($assets as $asset) {
            $object = $asset->storageObject;
            if (! $object instanceof StorageObject || $object->agency_id !== $agencyId || $object->status !== 'active') {
                continue;
            }

            $objectIds[(string) $object->id] = (string) $object->id;
            $versionNumbers[(int) $asset->current_version] = (int) $asset->current_version;
        }

        if ($objectIds === [] || $versionNumbers === []) {
            return [];
        }

        $versions = [];
        foreach (StorageObjectVersion::query()
            ->where('agency_id', $agencyId)
            ->whereIn('storage_object_id', array_values($objectIds))
            ->whereIn('version_number', array_values($versionNumbers))
            ->get() as $version) {
            $versions["{$version->storage_object_id}:{$version->version_number}"] = $version;
        }

        return $versions;
    }

    private function mapPublishedAsset(
        GalleryAccessContext $context,
        GalleryAsset $asset,
        ?StorageObjectVersion $preloadedVersion = null,
        bool $versionPreloaded = false,
    ): ?AuthorizedGalleryAsset {
        $object = $asset->storageObject;
        if (! $object instanceof StorageObject || $object->agency_id !== $context->agencyId || $object->status !== 'active') {
            return null;
        }

        $version = $versionPreloaded
            ? $preloadedVersion
            : StorageObjectVersion::query()
                ->where('agency_id', $context->agencyId)
                ->where('storage_object_id', $object->id)
                ->where('version_number', $asset->current_version)
                ->first();

        return new AuthorizedGalleryAsset(
            agencyId: $context->agencyId,
            galleryId: $context->galleryId,
            assetId: (string) $asset->id,
            assetVersion: (int) $asset->current_version,
            mimeType: $version !== null ? (string) $version->mime_type : (string) $object->mime_type,
            width: $version !== null ? $version->width : $object->width,
            height: $version !== null ? $version->height : $object->height,
            downloadAllowed: $context->downloadAllowed,
            watermarkRequired: $context->watermarkRequired,
        );
    }
}
