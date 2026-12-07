<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Services;

use App\Modules\MediaAndGalleries\Exceptions\MediaAccessException;
use finfo;
use Illuminate\Support\Facades\Storage;

final class PrivateMediaValidator
{
    public const int DEFAULT_MAX_WIDTH = 10000;

    public const int DEFAULT_MAX_HEIGHT = 10000;

    public const int DEFAULT_MAX_PIXELS = 40_000_000;

    /**
     * Normalize a relative storage path inside a private disk and reject traversal, null bytes,
     * drive prefixes, or symlinks escaping the private root.
     */
    public function resolveContainedPath(string $disk, string $relativePath): string
    {
        if ($relativePath === '' || str_contains($relativePath, "\0")) {
            throw new MediaAccessException('Invalid private storage path.');
        }

        if (str_starts_with($relativePath, '/') || str_starts_with($relativePath, '\\') || preg_match('/\A[A-Za-z]:/', $relativePath) === 1) {
            throw new MediaAccessException('Absolute storage paths are forbidden.');
        }

        $segments = explode('/', str_replace('\\', '/', $relativePath));
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new MediaAccessException('Path traversal or empty segment detected in private storage path.');
            }
        }

        $root = Storage::disk($disk)->path('');
        $canonicalRoot = realpath($root);
        if ($canonicalRoot === false) {
            throw new MediaAccessException('Private media storage root does not exist.');
        }

        $candidate = $canonicalRoot.DIRECTORY_SEPARATOR.implode(DIRECTORY_SEPARATOR, $segments);
        if (! file_exists($candidate) || is_link($candidate)) {
            throw new MediaAccessException('Private media object is missing or is an unsafe symbolic link.');
        }

        $canonicalCandidate = realpath($candidate);
        if ($canonicalCandidate === false) {
            throw new MediaAccessException('Unable to resolve canonical private media path.');
        }

        $normalizedRoot = rtrim(str_replace('\\', '/', $canonicalRoot), '/').'/';
        $normalizedCandidate = str_replace('\\', '/', $canonicalCandidate);

        if (! str_starts_with($normalizedCandidate, $normalizedRoot)) {
            throw new MediaAccessException('Resolved private media path escapes storage root.');
        }

        return $canonicalCandidate;
    }

    /**
     * Validate an image file against size bounds, actual MIME signature, and decoded raster dimensions.
     *
     * @param  list<string>|null  $allowedMimeTypes
     * @return array{mime_type: string, byte_size: int, width: int, height: int}
     */
    public function validateImageFile(
        string $disk,
        string $relativePath,
        ?int $maxBytes = null,
        ?array $allowedMimeTypes = null,
    ): array {
        $fullPath = $this->resolveContainedPath($disk, $relativePath);

        if (! is_file($fullPath) || ! is_readable($fullPath)) {
            throw new MediaAccessException('Private media file is not readable.');
        }

        $byteSize = filesize($fullPath);
        if ($byteSize === false || $byteSize <= 0) {
            throw new MediaAccessException('Private media file is empty.');
        }

        $effectiveMaxBytes = $maxBytes ?? (int) config('media.storage.max_upload_bytes', 26214400);
        if ($byteSize > $effectiveMaxBytes) {
            throw new MediaAccessException('Media file exceeds allowed maximum byte size.');
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo->file($fullPath);
        if (! is_string($detectedMime) || $detectedMime === '') {
            throw new MediaAccessException('Unable to inspect media MIME signature.');
        }

        /** @var list<string> $permitted */
        $permitted = $allowedMimeTypes ?? config('media.storage.allowed_mime_types', ['image/jpeg', 'image/png', 'image/webp']);
        if (! in_array($detectedMime, $permitted, true)) {
            throw new MediaAccessException(sprintf('Unsupported media MIME type [%s].', $detectedMime));
        }

        $imageInfo = @getimagesize($fullPath);
        if ($imageInfo === false) {
            throw new MediaAccessException('Media file could not be decoded as a valid raster image.');
        }

        $width = (int) $imageInfo[0];
        $height = (int) $imageInfo[1];
        $imageType = (int) $imageInfo[2];
        $decodedMime = image_type_to_mime_type($imageType);

        if ($decodedMime !== $detectedMime) {
            throw new MediaAccessException('Decoded raster format does not match detected MIME signature.');
        }

        if ($width <= 0 || $height <= 0 || $width > self::DEFAULT_MAX_WIDTH || $height > self::DEFAULT_MAX_HEIGHT || ($width * $height) > self::DEFAULT_MAX_PIXELS) {
            throw new MediaAccessException('Image dimensions are out of safe processing bounds.');
        }

        return [
            'mime_type' => $detectedMime,
            'byte_size' => $byteSize,
            'width' => $width,
            'height' => $height,
        ];
    }
}
