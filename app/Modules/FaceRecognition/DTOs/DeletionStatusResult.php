<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\DTOs;

use App\Modules\FaceRecognition\Enums\DeletionPhase;

final readonly class DeletionStatusResult
{
    public function __construct(
        public ?string $providerCollectionId,
        public DeletionPhase $phase,
        public string $collectionStatus,
        public bool $verifiedZero,
        public int $attempts,
        public ?string $deletionClass = null,
        public ?string $workflowId = null,
        public ?string $workflowStatus = null,
        public ?string $scope = null,
        public ?string $deletionId = null,
        public ?string $failureCode = null,
    ) {}
}
