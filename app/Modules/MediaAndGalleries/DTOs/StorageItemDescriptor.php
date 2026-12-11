<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\DTOs;

use DateTimeImmutable;
use InvalidArgumentException;

final readonly class StorageItemDescriptor
{
    public function __construct(
        public string $externalFileId,
        public ?string $parentFolderId,
        public string $name,
        public string $mimeType,
        public int $byteSize,
        public bool $isFolder,
        public ?string $contentChecksum = null,
        public ?string $externalVersion = null,
        public ?DateTimeImmutable $modifiedAt = null,
        public ?int $width = null,
        public ?int $height = null,
        public bool $isTrashed = false,
        public bool $accessRevoked = false,
        public bool $canAddChildren = false,
    ) {
        if (trim($externalFileId) === '' || trim($name) === '' || $byteSize < 0) {
            throw new InvalidArgumentException('Invalid storage item descriptor.');
        }
    }
}
