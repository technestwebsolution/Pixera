<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\DTOs;

use Closure;
use InvalidArgumentException;

final class PrivateAssetHandle
{
    /** @param (Closure(): void)|null $cleanup */
    public function __construct(
        public readonly string $agencyId,
        public readonly string $galleryId,
        public readonly string $assetId,
        public readonly int $assetVersion,
        public readonly string $localPath,
        public readonly string $mimeType,
        public readonly int $byteSize,
        private readonly ?Closure $cleanup = null,
    ) {
        if (trim($localPath) === '' || $byteSize <= 0 || $assetVersion <= 0) {
            throw new InvalidArgumentException('Invalid private asset handle.');
        }
    }

    public function close(): void
    {
        if ($this->cleanup !== null) {
            ($this->cleanup)();
        }
    }
}
