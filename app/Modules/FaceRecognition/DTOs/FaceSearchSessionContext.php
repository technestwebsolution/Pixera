<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\DTOs;

use InvalidArgumentException;

final readonly class FaceSearchSessionContext
{
    public function __construct(
        public string $searchSessionId,
        public string $agencyId,
        public string $galleryId,
        public string $subjectId,
        public string $authorizationId,
        public string $provider,
        public string $providerAccountNamespace,
        public string $collectionId,
        public int $indexGeneration,
        public int $lifecycleGeneration,
    ) {
        foreach ([
            $searchSessionId,
            $agencyId,
            $galleryId,
            $subjectId,
            $authorizationId,
            $provider,
            $providerAccountNamespace,
            $collectionId,
        ] as $value) {
            if (trim($value) === '') {
                throw new InvalidArgumentException('Search session context fields cannot be empty.');
            }
        }
        if ($indexGeneration <= 0 || $lifecycleGeneration <= 0) {
            throw new InvalidArgumentException('Generations must be positive.');
        }
    }
}
