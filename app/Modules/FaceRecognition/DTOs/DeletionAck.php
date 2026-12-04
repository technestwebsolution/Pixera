<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\DTOs;

final readonly class DeletionAck
{
    public function __construct(
        public bool $deleted,
        public string $providerCollectionId,
        public string $providerPhotoId,
        public string $mode,
        public bool $restorable,
        public ?bool $found = null,
    ) {}
}
