<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Services;

use App\Modules\FaceRecognition\DTOs\PreparedFaceImage;
use App\Modules\MediaAndGalleries\Contracts\MediaStorageProvider;
use App\Modules\MediaAndGalleries\Exceptions\MediaAccessException;
use App\Modules\MediaAndGalleries\Models\GalleryAsset;
use App\Modules\MediaAndGalleries\Models\StorageObject;
use App\Modules\MediaAndGalleries\Models\StorageObjectVersion;
use App\Modules\MediaAndGalleries\Services\Providers\GoogleDriveAdapter;
use GdImage;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Retrieves authorized original photograph streams from private staging or Google Drive
 * (never reusing 320/640 gallery thumbnails), enforces SightRadar 30 MB & pixel limits,
 * applies EXIF orientation correction, and prepares metadata-stripped JPEG input in private temp storage.
 */
final class FaceImagePreparationService
{
    public function __construct(
        private readonly ?MediaStorageProvider $storageProvider,
        private readonly PrivateMediaValidator $mediaValidator,
    ) {}

    public function prepareForAsset(
        string $agencyId,
        string $galleryId,
        string $assetId,
        int $expectedAssetVersion,
        ?int $expectedConnectionGeneration = null,
    ): PreparedFaceImage {
        $asset = GalleryAsset::query()
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $galleryId)
            ->where('id', $assetId)
            ->where('publication_status', 'published')
            ->first();

        if ($asset === null) {
            throw new MediaAccessException('Target photograph is not published or available for face indexing.');
        }

        if ((int) $asset->current_version !== $expectedAssetVersion) {
            throw new MediaAccessException('Photograph version changed prior to private image preparation.');
        }

        $object = StorageObject::query()
            ->where('agency_id', $agencyId)
            ->where('id', $asset->storage_object_id)
            ->where('status', 'active')
            ->first();

        if ($object === null) {
            throw new MediaAccessException('Active storage object is unavailable for target photograph.');
        }

        $version = StorageObjectVersion::query()
            ->where('agency_id', $agencyId)
            ->where('storage_object_id', $object->id)
            ->where('version_number', $expectedAssetVersion)
            ->first();

        if ($version === null) {
            throw new MediaAccessException('Storage object version metadata could not be resolved.');
        }

        $disk = (string) config('media.storage.private_disk', 'local');
        $diskRoot = Storage::disk($disk)->path('');
        if (! is_dir($diskRoot)) {
            @mkdir($diskRoot, 0750, true);
        }
        $canonicalRoot = realpath($diskRoot);
        if ($canonicalRoot === false) {
            throw new MediaAccessException('Private storage disk root cannot be initialized.');
        }

        $tempDir = trim((string) config('media.storage.temp_directory', 'media-temp'), '/');
        $sourceRelPath = null;
        $cleanupSource = false;

        if (is_string($version->private_storage_path) && trim($version->private_storage_path) !== '') {
            $sourceRelPath = $version->private_storage_path;
        } else {
            if ($object->storage_connection_id === null || $object->external_file_id === null) {
                throw new MediaAccessException('No Google Drive source file reference exists for face preparation.');
            }
            $sourceRelPath = $tempDir.'/face-src-'.Str::uuid().'.bin';
            $destPath = $canonicalRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $sourceRelPath);
            $cleanupSource = true;

            $maxSourceBytes = max(
                (int) config('face_recognition.indexing.max_image_bytes', 31457280),
                (int) config('media.storage.max_upload_bytes', 26214400),
            );

            $provider = $this->storageProvider ?? app(MediaStorageProvider::class);

            if ($provider instanceof GoogleDriveAdapter) {
                $provider->downloadBoundedToPrivateTemp(
                    agencyId: $agencyId,
                    connectionId: (string) $object->storage_connection_id,
                    externalFileId: (string) $object->external_file_id,
                    destinationPath: $destPath,
                    maxBytes: $maxSourceBytes,
                    expectedConnectionGeneration: $expectedConnectionGeneration,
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

        try {
            $validated = $this->mediaValidator->validateImageFile($disk, $sourceRelPath);
            $sourceFullPath = $this->mediaValidator->resolveContainedPath($disk, $sourceRelPath);
            $sourceContentChecksum = hash_file('sha256', $sourceFullPath) ?: null;

            $width = (int) $validated['width'];
            $height = (int) $validated['height'];
            $maxPixels = max(1000000, (int) config('face_recognition.indexing.max_input_pixels', 100000000));
            if (($width * $height) > $maxPixels) {
                throw new MediaAccessException('Photograph pixel dimensions exceed recognition preparation safety ceiling.');
            }

            $maxDecodedBytes = max(1048576, (int) config('face_recognition.indexing.max_decoded_bytes', 128 * 1024 * 1024));
            if (($width * $height * 4) > $maxDecodedBytes) {
                throw new MediaAccessException('Photograph decoded RGBA memory exceeds recognition safety limit.');
            }

            $preparedRelPath = $tempDir.'/face-prep-'.Str::uuid().'.jpg';
            $preparedFullPath = $canonicalRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $preparedRelPath);
            $preparedDir = dirname($preparedFullPath);
            if (! is_dir($preparedDir) && ! @mkdir($preparedDir, 0750, true) && ! is_dir($preparedDir)) {
                throw new MediaAccessException('Unable to create private face preparation directory.');
            }

            [$outW, $outH, $exifRotated] = $this->renderRecognitionJpeg(
                sourceFullPath: $sourceFullPath,
                sourceMime: $validated['mime_type'],
                destinationFullPath: $preparedFullPath,
            );

            clearstatcache(true, $preparedFullPath);
            $outSize = @filesize($preparedFullPath);
            $maxEncoded = (int) config('face_recognition.indexing.max_image_bytes', 31457280);
            if ($outSize === false || $outSize <= 0 || $outSize > $maxEncoded) {
                @unlink($preparedFullPath);
                throw new MediaAccessException('Prepared face recognition image violated SightRadar 30 MB encoded constraint.');
            }

            return new PreparedFaceImage(
                disk: $disk,
                relativePath: $preparedRelPath,
                absolutePath: $preparedFullPath,
                mimeType: 'image/jpeg',
                byteSize: (int) $outSize,
                width: $outW,
                height: $outH,
                originalWidth: $width,
                originalHeight: $height,
                exifRotated: $exifRotated,
                sourceContentChecksum: $sourceContentChecksum,
            );
        } catch (Throwable $e) {
            throw $e;
        } finally {
            if ($cleanupSource) {
                try {
                    Storage::disk($disk)->delete($sourceRelPath);
                } catch (Throwable) {
                    // Scheduled temp cleanup reclaims orphaned temp files if immediate unlink fails.
                }
            }
        }
    }

    public function cleanupPreparedImage(?PreparedFaceImage $prepared): void
    {
        if ($prepared === null) {
            return;
        }

        if (is_file($prepared->absolutePath)) {
            @unlink($prepared->absolutePath);
        }
    }

    /**
     * Decode source, apply EXIF orientation rotation, downscale only above recognition ceiling
     * (never compressing to 320/640 thumbnails), and strip EXIF/IPTC metadata via clean JPEG re-encode.
     *
     * @return array{0: int, 1: int, 2: bool}
     */
    private function renderRecognitionJpeg(
        string $sourceFullPath,
        string $sourceMime,
        string $destinationFullPath,
    ): array {
        $orientation = 1;
        if ($sourceMime === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($sourceFullPath);
            if (is_array($exif) && isset($exif['Orientation']) && is_numeric($exif['Orientation'])) {
                $orientation = (int) $exif['Orientation'];
            }
        }

        $image = match ($sourceMime) {
            'image/jpeg' => @imagecreatefromjpeg($sourceFullPath),
            'image/png' => @imagecreatefrompng($sourceFullPath),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($sourceFullPath) : false,
            default => false,
        };

        if (! $image instanceof GdImage) {
            throw new MediaAccessException('Unable to decode photograph for face recognition preparation.');
        }

        $exifRotated = false;
        try {
            [$oriented, $exifRotated] = $this->applyExifOrientation($image, $orientation);
            $image = $oriented;

            $srcW = imagesx($image);
            $srcH = imagesy($image);
            $maxEdge = max(640, (int) config('face_recognition.indexing.max_prepare_edge', 2048));
            $longest = max($srcW, $srcH);

            $targetW = $srcW;
            $targetH = $srcH;
            if ($longest > $maxEdge) {
                $scale = $maxEdge / $longest;
                $targetW = max(1, (int) round($srcW * $scale));
                $targetH = max(1, (int) round($srcH * $scale));
            }

            $canvas = imagecreatetruecolor($targetW, $targetH);
            if (! $canvas instanceof GdImage) {
                throw new MediaAccessException('Unable to allocate recognition output canvas.');
            }

            try {
                if (! imagecopyresampled($canvas, $image, 0, 0, 0, 0, $targetW, $targetH, $srcW, $srcH)) {
                    throw new MediaAccessException('Failed resizing image for face recognition preparation.');
                }

                $quality = max(75, min(96, (int) config('face_recognition.indexing.jpeg_quality', 90)));
                if (! imagejpeg($canvas, $destinationFullPath, $quality)) {
                    throw new MediaAccessException('Failed encoding clean JPEG recognition payload.');
                }

                return [$targetW, $targetH, $exifRotated];
            } finally {
                unset($canvas);
            }
        } finally {
            unset($image);
        }
    }

    /**
     * @return array{0: GdImage, 1: bool}
     */
    private function applyExifOrientation(GdImage $image, int $orientation): array
    {
        if ($orientation <= 1 || $orientation > 8) {
            return [$image, false];
        }

        $rotated = $image;
        $changed = true;

        switch ($orientation) {
            case 2:
                imageflip($image, IMG_FLIP_HORIZONTAL);
                break;
            case 3:
                $tmp = imagerotate($image, 180, 0);
                if ($tmp instanceof GdImage) {
                    $rotated = $tmp;
                }
                break;
            case 4:
                imageflip($image, IMG_FLIP_VERTICAL);
                break;
            case 5:
                imageflip($image, IMG_FLIP_HORIZONTAL);
                $tmp = imagerotate($image, 270, 0);
                if ($tmp instanceof GdImage) {
                    $rotated = $tmp;
                }
                break;
            case 6:
                $tmp = imagerotate($image, 270, 0);
                if ($tmp instanceof GdImage) {
                    $rotated = $tmp;
                }
                break;
            case 7:
                imageflip($image, IMG_FLIP_HORIZONTAL);
                $tmp = imagerotate($image, 90, 0);
                if ($tmp instanceof GdImage) {
                    $rotated = $tmp;
                }
                break;
            case 8:
                $tmp = imagerotate($image, 90, 0);
                if ($tmp instanceof GdImage) {
                    $rotated = $tmp;
                }
                break;
            default:
                $changed = false;
        }

        return [$rotated, $changed];
    }
}
