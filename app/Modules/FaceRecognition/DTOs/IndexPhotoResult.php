<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\DTOs;

final readonly class IndexPhotoResult
{
    /**
     * @param  list<array{faceIndex: int, pointId: string, detScore: ?float}>  $faces
     */
    public function __construct(
        public string $providerCollectionId,
        public string $providerPhotoId,
        public int $detectedFaceCount,
        public int $indexedFaceCount,
        public int $rejectedFaceCount,
        public array $faces,
        public ?string $modelVersion = null,
        public ?int $creditsRemaining = null,
    ) {}
}
