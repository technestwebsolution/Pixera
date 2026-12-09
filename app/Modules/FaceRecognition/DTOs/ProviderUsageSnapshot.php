<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\DTOs;

final readonly class ProviderUsageSnapshot
{
    public function __construct(
        public string $provider,
        public ?int $creditsRemaining = null,
        public ?string $currency = null,
        public ?int $totalOperations = null,
        public ?int $totalCreditsUsed = null,
    ) {}
}
