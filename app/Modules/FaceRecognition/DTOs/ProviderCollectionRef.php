<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\DTOs;

use InvalidArgumentException;

final readonly class ProviderCollectionRef
{
    public function __construct(
        public string $provider,
        public string $externalCollectionId,
        public string $status,
        public ?int $faceCount = null,
        public ?int $photoCount = null,
        public ?string $agencyId = null,
        public ?string $galleryId = null,
        public ?string $providerAccountNamespace = null,
        public ?string $collectionId = null,
        public int $indexGeneration = 1,
    ) {
        if (trim($provider) === '' || trim($externalCollectionId) === '' || trim($status) === '' || $indexGeneration <= 0) {
            throw new InvalidArgumentException('Invalid provider collection reference.');
        }
    }
}
