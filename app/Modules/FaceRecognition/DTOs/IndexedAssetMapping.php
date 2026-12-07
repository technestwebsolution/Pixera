<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\DTOs;

use InvalidArgumentException;

/**
 * Trusted collection-scoped photo-to-asset mapping resolved by repository queries in Phase C+;
 * never constructed directly from untrusted client request arrays.
 */
final readonly class IndexedAssetMapping
{
    public function __construct(
        public string $agencyId,
        public string $galleryId,
        public string $provider,
        public string $providerAccountNamespace,
        public string $collectionId,
        public int $indexGeneration,
        public string $providerPhotoId,
        public string $assetId,
        public int $assetVersion,
    ) {
        foreach ([
            $agencyId,
            $galleryId,
            $provider,
            $providerAccountNamespace,
            $collectionId,
            $providerPhotoId,
            $assetId,
        ] as $value) {
            if (trim($value) === '') {
                throw new InvalidArgumentException('Indexed asset mapping references cannot be empty.');
            }
        }
        if ($indexGeneration <= 0 || $assetVersion <= 0) {
            throw new InvalidArgumentException('Index generation and asset version must be positive.');
        }
    }
}
