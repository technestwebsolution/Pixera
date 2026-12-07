<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Services;

use App\Modules\FaceRecognition\Contracts\FaceSearchSessionRepository;
use App\Modules\FaceRecognition\DTOs\PrivateSelfieInput;
use App\Modules\FaceRecognition\Models\TemporarySelfie;
use App\Modules\MediaAndGalleries\Contracts\PrivateFileUnlinker;
use App\Modules\MediaAndGalleries\DTOs\GalleryAccessContext;
use App\Modules\MediaAndGalleries\Exceptions\MediaAccessException;
use App\Modules\MediaAndGalleries\Services\PrivateMediaValidator;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Validates, EXIF-normalizes, downscales, metadata-strips, and privately stages
 * guest selfie uploads inside M07 without persisting bytes in public storage or Google Drive.
 */
final class SelfiePreparationService
{
    public function __construct(
        private readonly PrivateMediaValidator $mediaValidator,
        private readonly PrivateFileUnlinker $unlinker,
        private readonly FaceSearchSessionRepository $searches,
        private readonly ?BiometricApprovalPolicy $approvalPolicy = null,
    ) {}

    /**
     * @return array{
     *     selfie: TemporarySelfie,
     *     input: PrivateSelfieInput,
     *     timing: array{
     *         validation_ms: float,
     *         image_prep_ms: float,
     *         selfie_max_edge: int,
     *         selfie_jpeg_quality: int,
     *         selfie_benchmark_variant?: string
     *     }
     * }
     */
    public function prepareUploadedSelfie(GalleryAccessContext $context, UploadedFile $file): array
    {
        if (! $file->isValid()) {
            throw new MediaAccessException('Uploaded selfie transfer failed or was incomplete.');
        }

        $disk = (string) config('media.storage.private_disk', 'local');
        $tempRootDir = trim((string) config('media.storage.temp_directory', 'media-temp'), '/');
        $selfieDir = sprintf('%s/selfies/%s/%s', $tempRootDir, $context->agencyId, $context->galleryId);
        $rawRelPath = sprintf('%s/raw-%s.bin', $selfieDir, Str::uuid());
        $preparedRelPath = sprintf('%s/selfie-%s.jpg', $selfieDir, Str::uuid());

        $diskRoot = Storage::disk($disk)->path('');
        if (! is_dir($diskRoot)) {
            @mkdir($diskRoot, 0750, true);
        }
        $canonicalRoot = realpath($diskRoot);
        if ($canonicalRoot === false) {
            throw new MediaAccessException('Private storage disk root could not be initialized.');
        }

        $rawFullPath = $canonicalRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $rawRelPath);
        $preparedFullPath = $canonicalRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $preparedRelPath);
        $targetDir = dirname($rawFullPath);
        if (! is_dir($targetDir) && ! @mkdir($targetDir, 0750, true) && ! is_dir($targetDir)) {
            throw new MediaAccessException('Unable to create private selfie temporary directory.');
        }

        $sourcePathname = $file->getRealPath() ?: $file->getPathname();
        $rawBytes = @file_get_contents($sourcePathname);
        if (! is_string($rawBytes) || $rawBytes === '') {
            throw new MediaAccessException('Uploaded selfie image payload is empty or unreadable.');
        }

        if (@file_put_contents($rawFullPath, $rawBytes, LOCK_EX) === false) {
            throw new MediaAccessException('Unable to stage private selfie for validation.');
        }

        $cleanupPrepared = true;

        try {
            $tValStart = hrtime(true);
            $maxSelfieBytes = max(65536, (int) config('face_recognition.search.max_selfie_bytes', 10485760));
            $validated = $this->mediaValidator->validateImageFile($disk, $rawRelPath, $maxSelfieBytes);
            $validatedRawPath = $this->mediaValidator->resolveContainedPath($disk, $rawRelPath);
            $rawSourceChecksum = hash_file('sha256', $validatedRawPath) ?: null;

            $width = (int) $validated['width'];
            $height = (int) $validated['height'];
            if ($width < 64 || $height < 64) {
                throw new MediaAccessException('Selfie resolution is too small for reliable face matching.');
            }

            $maxPixels = max(1000000, (int) config('face_recognition.search.max_selfie_pixels', 40000000));
            if (($width * $height) > $maxPixels) {
                throw new MediaAccessException('Selfie pixel dimensions exceed safety ceiling.');
            }

            $maxDecodedBytes = max(1048576, (int) config('face_recognition.search.max_selfie_decoded_bytes', 128 * 1024 * 1024));
            if (($width * $height * 4) > $maxDecodedBytes) {
                throw new MediaAccessException('Selfie decoded image memory exceeds safety ceiling.');
            }
            $validationMs = round((hrtime(true) - $tValStart) / 1_000_000, 2);

            $encoding = ($this->approvalPolicy ?? app(BiometricApprovalPolicy::class))->resolveSelfieEncodingParameters();

            $tPrepStart = hrtime(true);
            $this->renderCleanSelfieJpeg(
                sourceFullPath: $validatedRawPath,
                sourceMime: $validated['mime_type'],
                destinationFullPath: $preparedFullPath,
                maxEdge: $encoding['max_edge'],
                quality: $encoding['jpeg_quality'],
            );

            clearstatcache(true, $preparedFullPath);
            $preparedSize = @filesize($preparedFullPath);
            if ($preparedSize === false || $preparedSize <= 0 || $preparedSize > $maxSelfieBytes) {
                throw new MediaAccessException('Prepared selfie image exceeded allowed size bounds.');
            }

            $ttlSeconds = max(60, (int) config('face_recognition.search.selfie_ttl_seconds', 900));
            $selfieRecord = $this->searches->stageTemporarySelfie(
                context: $context,
                disk: $disk,
                relativePath: $preparedRelPath,
                expiresAt: now()->addSeconds($ttlSeconds)->toDateTimeImmutable(),
            );
            $imagePrepMs = round((hrtime(true) - $tPrepStart) / 1_000_000, 2);

            $cleanupPrepared = false;

            $input = new PrivateSelfieInput(
                agencyId: $context->agencyId,
                galleryId: $context->galleryId,
                subjectId: $context->subjectId,
                localFilePath: $preparedFullPath,
                mimeType: 'image/jpeg',
                byteSize: (int) $preparedSize,
                maxSelfieBytes: $maxSelfieBytes,
                sourceContentChecksum: $rawSourceChecksum,
            );

            $timing = [
                'validation_ms' => $validationMs,
                'image_prep_ms' => $imagePrepMs,
                'selfie_max_edge' => $encoding['max_edge'],
                'selfie_jpeg_quality' => $encoding['jpeg_quality'],
            ];
            if ($encoding['benchmark_variant'] !== null) {
                $timing['selfie_benchmark_variant'] = $encoding['benchmark_variant'];
            }

            return [
                'selfie' => $selfieRecord,
                'input' => $input,
                'timing' => $timing,
            ];
        } catch (Throwable $e) {
            if ($cleanupPrepared) {
                $this->unlinker->deleteContainedFile($disk, $preparedRelPath);
            }
            throw $e;
        } finally {
            $this->unlinker->deleteContainedFile($disk, $rawRelPath);
        }
    }

    private function renderCleanSelfieJpeg(
        string $sourceFullPath,
        string $sourceMime,
        string $destinationFullPath,
        int $maxEdge = 1024,
        int $quality = 90,
    ): void {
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
            throw new MediaAccessException('Unable to decode uploaded selfie image.');
        }

        try {
            $image = $this->applyExifOrientation($image, $orientation);
            $srcW = imagesx($image);
            $srcH = imagesy($image);
            $maxEdge = max(256, min(2048, $maxEdge));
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
                throw new MediaAccessException('Unable to allocate clean selfie image buffer.');
            }

            try {
                if (! imagecopyresampled($canvas, $image, 0, 0, 0, 0, $targetW, $targetH, $srcW, $srcH)) {
                    throw new MediaAccessException('Failed resizing selfie image cleanly.');
                }

                $quality = max(75, min(95, $quality));
                if (! imagejpeg($canvas, $destinationFullPath, $quality)) {
                    throw new MediaAccessException('Failed encoding clean JPEG selfie.');
                }
            } finally {
                unset($canvas);
            }
        } finally {
            unset($image);
        }
    }

    private function applyExifOrientation(GdImage $image, int $orientation): GdImage
    {
        if ($orientation <= 1 || $orientation > 8) {
            return $image;
        }

        return match ($orientation) {
            2 => (function () use ($image): GdImage {
                imageflip($image, IMG_FLIP_HORIZONTAL);

                return $image;
            })(),
            3 => ($r = imagerotate($image, 180, 0)) instanceof GdImage ? $r : $image,
            4 => (function () use ($image): GdImage {
                imageflip($image, IMG_FLIP_VERTICAL);

                return $image;
            })(),
            5 => (function () use ($image): GdImage {
                imageflip($image, IMG_FLIP_HORIZONTAL);
                $r = imagerotate($image, 270, 0);

                return $r instanceof GdImage ? $r : $image;
            })(),
            6 => ($r = imagerotate($image, 270, 0)) instanceof GdImage ? $r : $image,
            7 => (function () use ($image): GdImage {
                imageflip($image, IMG_FLIP_HORIZONTAL);
                $r = imagerotate($image, 90, 0);

                return $r instanceof GdImage ? $r : $image;
            })(),
            8 => ($r = imagerotate($image, 90, 0)) instanceof GdImage ? $r : $image,
        };
    }
}
