<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Services;

use App\Modules\MediaAndGalleries\Contracts\MediaStorageProvider;
use App\Modules\MediaAndGalleries\Exceptions\MediaAccessException;
use App\Modules\MediaAndGalleries\Models\AgencyStorageConnection;
use App\Modules\MediaAndGalleries\Models\AssetVariant;
use App\Modules\MediaAndGalleries\Models\GalleryAsset;
use App\Modules\MediaAndGalleries\Models\StorageObject;
use App\Modules\MediaAndGalleries\Models\StorageObjectVersion;
use App\Modules\MediaAndGalleries\Services\Providers\GoogleDriveAdapter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Imagick;
use Throwable;

final class PrivateThumbnailService
{
    public function __construct(
        private readonly ?MediaStorageProvider $storageProvider,
        private readonly PrivateMediaValidator $mediaValidator,
        private readonly ThumbnailCacheManager $cacheManager,
    ) {}

    public function getOrGenerateVariant(
        string $agencyId,
        string $galleryId,
        string $assetId,
        int $expectedVersion,
        string $variantName,
    ): AssetVariant {
        $variantsConfig = config('media.thumbnail_cache.variants', []);
        if (! is_array($variantsConfig) || ! isset($variantsConfig[$variantName]) || ! is_array($variantsConfig[$variantName])) {
            throw new MediaAccessException('Requested thumbnail variant is unsupported.');
        }

        $asset = GalleryAsset::query()
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $galleryId)
            ->where('id', $assetId)
            ->whereIn('publication_status', ['draft', 'published', 'hidden'])
            ->with('storageObject')
            ->first();

        if ($asset === null || (int) $asset->current_version !== $expectedVersion) {
            throw new MediaAccessException('Requested asset version is missing or stale.');
        }

        $object = $asset->storageObject;
        if (! $object instanceof StorageObject || $object->agency_id !== $agencyId || $object->status !== 'active') {
            throw new MediaAccessException('Storage object is unavailable for thumbnail generation.');
        }

        if ((int) $object->current_version !== $expectedVersion) {
            throw new MediaAccessException('Storage object version is no longer current.');
        }

        $existing = $this->findReadyVariant($agencyId, (string) $object->id, $expectedVersion, $variantName);
        if ($existing !== null) {
            $this->cacheManager->recordCacheHit($existing);

            return $existing;
        }

        $this->cacheManager->recordCacheMiss();

        $lockKey = sprintf('pixera:thumb:%s:%s:v%d:%s', $agencyId, $object->id, $expectedVersion, $variantName);

        /** @var AssetVariant $generated */
        $generated = Cache::lock($lockKey, 60)->block(20, function () use (
            $agencyId,
            $galleryId,
            $assetId,
            $object,
            $expectedVersion,
            $variantName,
            $variantsConfig,
        ): AssetVariant {
            $rechecked = $this->findReadyVariant($agencyId, (string) $object->id, $expectedVersion, $variantName);
            if ($rechecked !== null) {
                $this->cacheManager->recordCacheHit($rechecked);

                return $rechecked;
            }

            $freshAsset = GalleryAsset::query()
                ->where('agency_id', $agencyId)
                ->where('gallery_id', $galleryId)
                ->where('id', $assetId)
                ->whereIn('publication_status', ['draft', 'published', 'hidden'])
                ->first();

            $freshObject = StorageObject::query()
                ->where('agency_id', $agencyId)
                ->where('id', $object->id)
                ->where('status', 'active')
                ->first();

            if ($freshAsset === null || $freshObject === null || (int) $freshAsset->current_version !== $expectedVersion || (int) $freshObject->current_version !== $expectedVersion) {
                throw new MediaAccessException('Asset version became stale prior to thumbnail generation.');
            }

            $versionRow = StorageObjectVersion::query()
                ->where('agency_id', $agencyId)
                ->where('storage_object_id', $freshObject->id)
                ->where('version_number', $expectedVersion)
                ->first();

            if ($versionRow === null) {
                throw new MediaAccessException('Storage object version metadata was not found.');
            }

            $capturedConnGen = null;
            if ($freshObject->storage_connection_id !== null) {
                $activeConn = AgencyStorageConnection::query()
                    ->where('agency_id', $agencyId)
                    ->where('id', $freshObject->storage_connection_id)
                    ->where('status', 'active')
                    ->first();
                if ($activeConn === null) {
                    throw new MediaAccessException('Storage connection is no longer active for thumbnail generation.');
                }
                $capturedConnGen = (int) $activeConn->lifecycle_generation;
            }

            $this->cacheManager->assertDiskReserveAvailable();

            $maxEdge = max(64, (int) ($variantsConfig[$variantName]['max_edge'] ?? 640));
            $quality = max(40, min(95, (int) ($variantsConfig[$variantName]['quality'] ?? 84)));

            return $this->renderAndPersistVariant(
                agencyId: $agencyId,
                galleryId: $galleryId,
                assetId: $assetId,
                object: $freshObject,
                version: $versionRow,
                variantName: $variantName,
                maxEdge: $maxEdge,
                quality: $quality,
                capturedConnGen: $capturedConnGen,
            );
        });

        return $generated;
    }

    private function findReadyVariant(string $agencyId, string $storageObjectId, int $assetVersion, string $variantName): ?AssetVariant
    {
        $row = AssetVariant::query()
            ->where('agency_id', $agencyId)
            ->where('storage_object_id', $storageObjectId)
            ->where('asset_version', $assetVersion)
            ->where('variant', $variantName)
            ->where('status', 'ready')
            ->first();

        if ($row === null) {
            return null;
        }

        try {
            $this->mediaValidator->resolveContainedPath((string) $row->disk, (string) $row->storage_path);

            return $row;
        } catch (Throwable) {
            $row->forceFill(['status' => 'evicted'])->save();

            return null;
        }
    }

    private function renderAndPersistVariant(
        string $agencyId,
        string $galleryId,
        string $assetId,
        StorageObject $object,
        StorageObjectVersion $version,
        string $variantName,
        int $maxEdge,
        int $quality,
        ?int $capturedConnGen,
    ): AssetVariant {
        $disk = $this->cacheManager->diskName();
        $diskRoot = Storage::disk($disk)->path('');
        if (! is_dir($diskRoot)) {
            @mkdir($diskRoot, 0750, true);
        }
        $canonicalRoot = realpath($diskRoot);
        if ($canonicalRoot === false) {
            throw new MediaAccessException('Unable to initialize private media storage root.');
        }

        $cleanupTempSource = false;
        $sourceRelPath = null;

        if (is_string($version->private_storage_path) && trim($version->private_storage_path) !== '') {
            $sourceRelPath = $version->private_storage_path;
        } else {
            if ($object->storage_connection_id === null || $object->external_file_id === null) {
                throw new MediaAccessException('No source binary location is available for thumbnail generation.');
            }
            $tempDir = trim((string) config('media.storage.temp_directory', 'media-temp'), '/');
            $sourceRelPath = $tempDir.'/thumb-src-'.Str::uuid().'.bin';
            $destPath = $canonicalRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $sourceRelPath);
            $cleanupTempSource = true;

            $provider = $this->storageProvider ?? app(MediaStorageProvider::class);

            if ($provider instanceof GoogleDriveAdapter) {
                $provider->downloadBoundedToPrivateTemp(
                    agencyId: $agencyId,
                    connectionId: (string) $object->storage_connection_id,
                    externalFileId: (string) $object->external_file_id,
                    destinationPath: $destPath,
                    maxBytes: (int) config('media.storage.max_upload_bytes', 26214400),
                    expectedConnectionGeneration: $capturedConnGen,
                    expectedChecksum: (string) $version->content_checksum,
                );
            } else {
                $provider->downloadToPrivateTemp(
                    agencyId: $agencyId,
                    connectionId: (string) $object->storage_connection_id,
                    externalFileId: (string) $object->external_file_id,
                    destinationPath: $destPath,
                );
            }
        }

        $partialOutputFullPath = null;

        try {
            $validated = $this->mediaValidator->validateImageFile($disk, $sourceRelPath);
            $this->assertDecoderMemoryWithinBudget($validated['width'], $validated['height']);
            $sourceFullPath = $this->mediaValidator->resolveContainedPath($disk, $sourceRelPath);

            [$targetMime, $extension] = $this->resolveOutputFormat();
            $finalRelPath = $this->cacheManager->buildRelativePath(
                agencyId: $agencyId,
                storageObjectId: (string) $object->id,
                assetVersion: (int) $version->version_number,
                variant: $variantName,
                extension: $extension,
            );
            $finalFullPath = $canonicalRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $finalRelPath);
            $finalDir = dirname($finalFullPath);
            if (! is_dir($finalDir) && ! @mkdir($finalDir, 0750, true) && ! is_dir($finalDir)) {
                throw new MediaAccessException('Unable to create private thumbnail cache directory.');
            }

            $partialOutputFullPath = $finalDir.DIRECTORY_SEPARATOR.'.tmp-'.Str::uuid().'.'.$extension;

            $dims = $this->resizeAndStripMetadata(
                sourceFullPath: $sourceFullPath,
                sourceMime: $validated['mime_type'],
                destinationFullPath: $partialOutputFullPath,
                targetMime: $targetMime,
                maxEdge: $maxEdge,
                quality: $quality,
            );

            clearstatcache(true, $partialOutputFullPath);
            $writtenSize = @filesize($partialOutputFullPath);
            if ($writtenSize === false || $writtenSize <= 0) {
                throw new MediaAccessException('Generated thumbnail output was empty.');
            }

            // Revalidate asset version and connection generation right before atomic cache publication.
            $stillValid = $this->isTargetStillCurrent(
                agencyId: $agencyId,
                galleryId: $galleryId,
                assetId: $assetId,
                objectId: (string) $object->id,
                expectedVersion: (int) $version->version_number,
                connectionId: $object->storage_connection_id,
                expectedConnGen: $capturedConnGen,
            );
            if (! $stillValid) {
                throw new MediaAccessException('Asset version or storage connection changed during thumbnail rendering.');
            }

            /** @var AssetVariant $published */
            $published = Cache::lock('pixera:media:cache-quota', 15)->block(10, function () use (
                $agencyId,
                $object,
                $version,
                $variantName,
                $disk,
                $partialOutputFullPath,
                $finalFullPath,
                $finalRelPath,
                $targetMime,
                $dims,
                $writtenSize,
            ): AssetVariant {
                $this->cacheManager->assertDiskReserveAvailable();

                if (! @rename($partialOutputFullPath, $finalFullPath)) {
                    throw new MediaAccessException('Failed to atomically commit private thumbnail file.');
                }

                $now = now();
                $variant = AssetVariant::query()->updateOrCreate(
                    [
                        'agency_id' => $agencyId,
                        'storage_object_id' => $object->id,
                        'asset_version' => (int) $version->version_number,
                        'variant' => $variantName,
                    ],
                    [
                        'disk' => $disk,
                        'storage_path' => $finalRelPath,
                        'mime_type' => $targetMime,
                        'width' => $dims['width'],
                        'height' => $dims['height'],
                        'byte_size' => (int) $writtenSize,
                        'status' => 'ready',
                        'source_checksum' => (string) $version->content_checksum,
                        'generated_at' => $now,
                        'last_accessed_at' => $now,
                    ],
                );

                $this->cacheManager->evictIfNeeded($agencyId, (string) $variant->id);

                return $variant->fresh();
            });

            $partialOutputFullPath = null;

            return $published;
        } finally {
            if ($partialOutputFullPath !== null && is_file($partialOutputFullPath)) {
                @unlink($partialOutputFullPath);
            }
            if ($cleanupTempSource) {
                $tempFull = $canonicalRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $sourceRelPath);
                if (is_file($tempFull)) {
                    @unlink($tempFull);
                }
            }
        }
    }

    private function isTargetStillCurrent(
        string $agencyId,
        string $galleryId,
        string $assetId,
        string $objectId,
        int $expectedVersion,
        ?string $connectionId,
        ?int $expectedConnGen,
    ): bool {
        $assetOk = GalleryAsset::query()
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $galleryId)
            ->where('id', $assetId)
            ->whereIn('publication_status', ['draft', 'published', 'hidden'])
            ->where('current_version', $expectedVersion)
            ->exists();

        if (! $assetOk) {
            return false;
        }

        $objectOk = StorageObject::query()
            ->where('agency_id', $agencyId)
            ->where('id', $objectId)
            ->where('status', 'active')
            ->where('current_version', $expectedVersion)
            ->exists();

        if (! $objectOk) {
            return false;
        }

        if ($connectionId !== null && $expectedConnGen !== null) {
            return AgencyStorageConnection::query()
                ->where('agency_id', $agencyId)
                ->where('id', $connectionId)
                ->where('status', 'active')
                ->where('lifecycle_generation', $expectedConnGen)
                ->exists();
        }

        return true;
    }

    private function assertDecoderMemoryWithinBudget(int $width, int $height): void
    {
        $maxDecodedBytes = max(1048576, (int) config('media.thumbnail_cache.max_decoded_bytes', 96 * 1024 * 1024));
        $estimatedRgbaBytes = $width * $height * 4;
        if ($estimatedRgbaBytes > $maxDecodedBytes) {
            throw new MediaAccessException('Source image decoded memory footprint exceeds worker safety limit.');
        }
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function resolveOutputFormat(): array
    {
        $configured = strtolower(trim((string) config('media.thumbnail_cache.format', 'webp')));
        if ($configured === 'webp' && ($this->imagickSupports('WEBP') || function_exists('imagewebp'))) {
            return ['image/webp', 'webp'];
        }

        return ['image/jpeg', 'jpg'];
    }

    private function imagickSupports(string $format): bool
    {
        if (! class_exists(Imagick::class)) {
            return false;
        }

        try {
            return Imagick::queryFormats($format) !== [];
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return array{width: int, height: int}
     */
    private function resizeAndStripMetadata(
        string $sourceFullPath,
        string $sourceMime,
        string $destinationFullPath,
        string $targetMime,
        int $maxEdge,
        int $quality,
    ): array {
        if (extension_loaded('imagick') && class_exists(Imagick::class)) {
            try {
                return $this->resizeWithImagick($sourceFullPath, $destinationFullPath, $targetMime, $maxEdge, $quality);
            } catch (Throwable) {
                // Fall back to GD when Imagick delegate is unavailable for the container format.
            }
        }

        return $this->resizeWithGd($sourceFullPath, $sourceMime, $destinationFullPath, $targetMime, $maxEdge, $quality);
    }

    /**
     * @return array{width: int, height: int}
     */
    private function resizeWithImagick(
        string $sourceFullPath,
        string $destinationFullPath,
        string $targetMime,
        int $maxEdge,
        int $quality,
    ): array {
        $imagick = new Imagick;
        try {
            $maxDecodedBytes = max(1048576, (int) config('media.thumbnail_cache.max_decoded_bytes', 96 * 1024 * 1024));
            if (defined('Imagick::RESOURCETYPE_MEMORY')) {
                $imagick->setResourceLimit(Imagick::RESOURCETYPE_MEMORY, $maxDecodedBytes);
            }
            if (defined('Imagick::RESOURCETYPE_AREA')) {
                $imagick->setResourceLimit(Imagick::RESOURCETYPE_AREA, $maxDecodedBytes);
            }
            $imagick->readImage($sourceFullPath);
            $imagick->autoOrient();
            $imagick->stripImage();

            $origW = max(1, $imagick->getImageWidth());
            $origH = max(1, $imagick->getImageHeight());
            [$newW, $newH] = $this->calculateScaledDimensions($origW, $origH, $maxEdge);

            if ($newW !== $origW || $newH !== $origH) {
                $imagick->thumbnailImage($newW, $newH, true, true);
            }

            $format = $targetMime === 'image/webp' ? 'webp' : 'jpeg';
            $imagick->setImageFormat($format);
            $imagick->setImageCompressionQuality($quality);
            if (! $imagick->writeImage($destinationFullPath)) {
                throw new MediaAccessException('Imagick failed writing generated thumbnail.');
            }

            return [
                'width' => max(1, $imagick->getImageWidth()),
                'height' => max(1, $imagick->getImageHeight()),
            ];
        } finally {
            $imagick->clear();
        }
    }

    /**
     * @return array{width: int, height: int}
     */
    private function resizeWithGd(
        string $sourceFullPath,
        string $sourceMime,
        string $destinationFullPath,
        string $targetMime,
        int $maxEdge,
        int $quality,
    ): array {
        if (! extension_loaded('gd')) {
            throw new MediaAccessException('Neither GD nor Imagick extension is available for thumbnail generation.');
        }

        $image = match ($sourceMime) {
            'image/jpeg' => @imagecreatefromjpeg($sourceFullPath),
            'image/png' => @imagecreatefrompng($sourceFullPath),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($sourceFullPath) : false,
            default => false,
        };

        if (! $image) {
            throw new MediaAccessException('Failed decoding source image raster with GD.');
        }

        try {
            if ($sourceMime === 'image/jpeg' && function_exists('exif_read_data')) {
                $exif = @exif_read_data($sourceFullPath);
                $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
                $image = $this->applyGdExifOrientation($image, $orientation);
            }

            $origW = max(1, imagesx($image));
            $origH = max(1, imagesy($image));
            [$newW, $newH] = $this->calculateScaledDimensions($origW, $origH, $maxEdge);

            $canvas = imagecreatetruecolor($newW, $newH);
            if (! $canvas) {
                throw new MediaAccessException('Failed creating destination GD canvas.');
            }

            try {
                if ($targetMime === 'image/webp') {
                    imagealphablending($canvas, false);
                    imagesavealpha($canvas, true);
                    $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
                    if ($transparent !== false) {
                        imagefill($canvas, 0, 0, $transparent);
                    }
                } else {
                    $white = imagecolorallocate($canvas, 255, 255, 255);
                    if ($white !== false) {
                        imagefill($canvas, 0, 0, $white);
                    }
                }

                if (! imagecopyresampled($canvas, $image, 0, 0, 0, 0, $newW, $newH, $origW, $origH)) {
                    throw new MediaAccessException('Failed resampling image into thumbnail canvas.');
                }

                if ($targetMime === 'image/webp' && ! function_exists('imagewebp')) {
                    throw new MediaAccessException('WebP encoding is unavailable in GD.');
                }

                $written = $targetMime === 'image/webp'
                    ? @imagewebp($canvas, $destinationFullPath, $quality)
                    : @imagejpeg($canvas, $destinationFullPath, $quality);

                if (! $written) {
                    throw new MediaAccessException('Failed encoding private thumbnail binary.');
                }

                return ['width' => $newW, 'height' => $newH];
            } finally {
                imagedestroy($canvas);
            }
        } finally {
            imagedestroy($image);
        }
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function calculateScaledDimensions(int $width, int $height, int $maxEdge): array
    {
        $longest = max($width, $height);
        if ($longest <= $maxEdge) {
            return [$width, $height];
        }

        $scale = $maxEdge / $longest;

        return [
            max(1, (int) round($width * $scale)),
            max(1, (int) round($height * $scale)),
        ];
    }

    private function applyGdExifOrientation(\GdImage $image, int $orientation): \GdImage
    {
        return match ($orientation) {
            2 => $this->flipGd($image, IMG_FLIP_HORIZONTAL),
            3 => $this->rotateGd($image, 180),
            4 => $this->flipGd($image, IMG_FLIP_VERTICAL),
            5 => $this->flipGd($this->rotateGd($image, -90), IMG_FLIP_HORIZONTAL),
            6 => $this->rotateGd($image, -90),
            7 => $this->flipGd($this->rotateGd($image, 90), IMG_FLIP_HORIZONTAL),
            8 => $this->rotateGd($image, 90),
            default => $image,
        };
    }

    private function rotateGd(\GdImage $image, float $angle): \GdImage
    {
        $rotated = @imagerotate($image, $angle, 0);
        if ($rotated instanceof \GdImage) {
            imagedestroy($image);

            return $rotated;
        }

        return $image;
    }

    private function flipGd(\GdImage $image, int $mode): \GdImage
    {
        @imageflip($image, $mode);

        return $image;
    }
}
