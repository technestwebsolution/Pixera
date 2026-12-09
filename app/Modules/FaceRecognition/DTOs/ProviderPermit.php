<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\DTOs;

final readonly class ProviderPermit
{
    public function __construct(
        public string $leaseId,
        public string $provider,
        public string $providerAccountNamespace,
        public string $pool,
        public int $slotNumber,
        public string $ownerToken,
    ) {}
}
