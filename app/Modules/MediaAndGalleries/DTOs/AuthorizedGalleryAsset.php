<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\DTOs;

final readonly class AuthorizedGalleryAsset
{
    public function __construct(
        public string $agencyId,
        public string $galleryId,
        public string $assetId,
        public int $assetVersion,
        public string $mimeType,
        public ?int $width,
        public ?int $height,
        public bool $downloadAllowed,
        public bool $watermarkRequired,
    ) {}
}
