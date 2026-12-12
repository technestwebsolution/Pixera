<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\DTOs;

use App\Modules\FaceRecognition\Enums\FaceSearchReason;

final readonly class FaceSearchProviderResult
{
    /**
     * @param  list<FaceMatchCandidate>  $matches
     * @param  array<string, mixed>  $httpTelemetry
     */
    public function __construct(
        public string $providerCollectionId,
        public array $matches,
        public FaceSearchReason $reason,
        public ?string $modelVersion = null,
        public ?int $creditsRemaining = null,
        public bool $truncated = false,
        public array $httpTelemetry = [],
    ) {}
}
