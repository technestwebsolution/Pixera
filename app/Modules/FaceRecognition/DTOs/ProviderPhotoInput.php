<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\DTOs;

use InvalidArgumentException;

final readonly class ProviderPhotoInput
{
    public string $providerPhotoId;

    public function __construct(
        public string $agencyId,
        public string $galleryId,
        public string $assetId,
        public int $assetVersion,
        public string $externalCollectionId,
        public int $indexGeneration,
        public string $localFilePath,
        public string $mimeType,
        public int $byteSize,
        int $maxImageBytes = 31457280,
    ) {
        foreach ([$agencyId, $galleryId, $assetId, $externalCollectionId, $localFilePath, $mimeType] as $field) {
            if (trim($field) === '') {
                throw new InvalidArgumentException('Photo input fields cannot be empty.');
            }
        }
        if ($assetVersion <= 0 || $indexGeneration <= 0 || $byteSize <= 0 || $byteSize > $maxImageBytes) {
            throw new InvalidArgumentException('Invalid asset version, index generation, or image size.');
        }

        // Deterministic opaque key scoped to collection + generation + tenant/gallery/asset + version
        // so cross-collection account uniqueness and replacement collections never collide.
        $digest = substr(hash('sha256', implode('|', [
            $externalCollectionId,
            (string) $indexGeneration,
            $agencyId,
            $galleryId,
            $assetId,
            (string) $assetVersion,
        ])), 0, 28);

        $this->providerPhotoId = 'px_ph_'.$digest.'_g'.$indexGeneration.'_v'.$assetVersion;
    }
}
