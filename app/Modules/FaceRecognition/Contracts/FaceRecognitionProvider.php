<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Contracts;

use App\Modules\FaceRecognition\DTOs\DeletionAck;
use App\Modules\FaceRecognition\DTOs\DeletionStatusResult;
use App\Modules\FaceRecognition\DTOs\DeletionWorkflowAck;
use App\Modules\FaceRecognition\DTOs\FaceDetectionResult;
use App\Modules\FaceRecognition\DTOs\FaceSearchProviderResult;
use App\Modules\FaceRecognition\DTOs\IndexPhotoResult;
use App\Modules\FaceRecognition\DTOs\PrivateSelfieInput;
use App\Modules\FaceRecognition\DTOs\ProviderCollectionKey;
use App\Modules\FaceRecognition\DTOs\ProviderCollectionRef;
use App\Modules\FaceRecognition\DTOs\ProviderPhotoInput;
use App\Modules\FaceRecognition\DTOs\ProviderUsageSnapshot;
use App\Modules\FaceRecognition\Enums\DeletionMode;

interface FaceRecognitionProvider
{
    public function providerName(): string;

    public function healthCheck(): bool;

    public function ensureCollection(ProviderCollectionKey $key): ProviderCollectionRef;

    public function getCollection(ProviderCollectionKey $key): ?ProviderCollectionRef;

    public function indexPhoto(ProviderCollectionRef $collection, ProviderPhotoInput $photo, string $idempotencyKey): IndexPhotoResult;

    public function searchBySelfie(
        ProviderCollectionRef $collection,
        PrivateSelfieInput $selfie,
        float $threshold,
        int $limit,
        string $idempotencyKey,
    ): FaceSearchProviderResult;

    public function detectFaces(PrivateSelfieInput $selfie, string $idempotencyKey): FaceDetectionResult;

    public function deletePhoto(ProviderCollectionRef $collection, string $providerPhotoId, DeletionMode $mode = DeletionMode::Compliance): DeletionAck;

    public function deleteCollection(ProviderCollectionRef $collection, DeletionMode $mode = DeletionMode::Compliance): DeletionWorkflowAck;

    public function collectionDeletionStatus(ProviderCollectionRef $collection): DeletionStatusResult;

    public function usageAndBalance(): ProviderUsageSnapshot;
}
