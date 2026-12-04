<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\DTOs;

final readonly class FaceMatchCandidate
{
    public function __construct(
        public string $providerPhotoId,
        public float $similarityScore,
        public ?int $faceIndex = null,
    ) {}
}
