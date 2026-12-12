<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\DTOs;

final readonly class FaceIndexingOutcome
{
    /**
     * @param  array<string, mixed>  $httpTelemetry
     */
    public function __construct(
        public string $status,
        public string $indexStateId,
        public string $providerPhotoId,
        public int $detectedFaceCount,
        public int $indexedFaceCount,
        public int $rejectedFaceCount,
        public int $creditsUsed,
        public int $estimatedMicroUsd,
        public bool $reconciliationRequired = false,
        public bool $retryable = false,
        public bool $walletExhausted = false,
        public ?string $errorCode = null,
        public array $httpTelemetry = [],
    ) {}
}
