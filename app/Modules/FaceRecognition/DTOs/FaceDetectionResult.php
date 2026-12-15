<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\DTOs;

final readonly class FaceDetectionResult
{
    /** @param array<string, mixed> $httpTelemetry */
    public function __construct(
        public int $detectedFaceCount,
        public int $gatedFaceCount,
        public ?int $creditsRemaining = null,
        public array $httpTelemetry = [],
    ) {}
}
