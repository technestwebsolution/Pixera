<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\DTOs;

final readonly class DeletionWorkflowAck
{
    public function __construct(
        public string $providerCollectionId,
        public string $status,
        public string $mode,
        public bool $restorable,
        public ?string $workflowId = null,
    ) {}
}
