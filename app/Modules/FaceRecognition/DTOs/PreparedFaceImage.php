<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\DTOs;

final readonly class PreparedFaceImage
{
    public function __construct(
        public string $disk,
        public string $relativePath,
        public string $absolutePath,
        public string $mimeType,
        public int $byteSize,
        public int $width,
        public int $height,
        public int $originalWidth,
        public int $originalHeight,
        public bool $exifRotated,
        public ?string $sourceContentChecksum = null,
    ) {}
}
