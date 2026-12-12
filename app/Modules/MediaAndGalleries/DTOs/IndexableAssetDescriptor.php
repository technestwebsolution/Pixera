<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\DTOs;

use InvalidArgumentException;

final readonly class IndexableAssetDescriptor
{
    public function __construct(
        public string $agencyId,
        public string $galleryId,
        public string $assetId,
        public int $assetVersion,
        public string $contentChecksum,
        public string $mimeType,
        public int $byteSize,
        public string $storageConnectionId,
        public string $externalRef,
    ) {
        foreach ([$agencyId, $galleryId, $assetId, $contentChecksum, $mimeType, $storageConnectionId, $externalRef] as $field) {
            if (trim($field) === '') {
                throw new InvalidArgumentException('Indexable asset descriptor fields cannot be empty.');
            }
        }
        if ($assetVersion <= 0 || $byteSize <= 0) {
            throw new InvalidArgumentException('Asset version and byte size must be positive.');
        }
    }
}
