<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Services;

use App\Modules\FaceRecognition\Contracts\BiometricDeletion;
use App\Modules\FaceRecognition\Contracts\BiometricDeletionRepository;
use App\Modules\FaceRecognition\DTOs\DeletionStatusResult;
use App\Modules\FaceRecognition\Enums\DeletionMode;
use App\Modules\FaceRecognition\Enums\DeletionPhase;
use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;
use App\Modules\FaceRecognition\Models\BiometricDeletionRecord;
use App\Modules\MediaAndGalleries\Contracts\GalleryAccess;
use App\Modules\MediaAndGalleries\DTOs\GalleryAccessContext;
use App\Modules\MediaAndGalleries\Enums\GalleryAccessMode;

final class EloquentBiometricDeletionService implements BiometricDeletion
{
    public function __construct(
        private readonly BiometricDeletionRepository $deletions,
        private readonly GalleryAccess $galleryAccess,
    ) {}

    public function requestSubjectErasure(GalleryAccessContext $context): string
    {
        if ($context->accessMode !== GalleryAccessMode::Personalized) {
            throw new BiometricAuthorizationException('Personalized gallery authorization is required to request biometric erasure.');
        }

        $existing = BiometricDeletionRecord::query()
            ->where('agency_id', $context->agencyId)
            ->where('gallery_id', $context->galleryId)
            ->where('subject_id', $context->subjectId)
            ->where('grant_id', $context->authorizationId)
            ->where('fenced_lifecycle_generation', $context->lifecycleGeneration)
            ->where('scope', 'subject_erasure')
            ->first();

        if ($existing !== null) {
            return (string) $existing->id;
        }

        $this->galleryAccess->assertSubjectEligible($context);

        return (string) $this->deletions->requestSubjectErasure($context, DeletionMode::Compliance)->id;
    }

    public function deletionStatus(GalleryAccessContext $context, string $deletionId): DeletionStatusResult
    {
        if ($context->accessMode !== GalleryAccessMode::Personalized || ($context->expiresAt !== null && $context->expiresAt <= now())) {
            throw new BiometricAuthorizationException('A current personalized erasure receipt is required.');
        }

        $record = BiometricDeletionRecord::query()
            ->where('agency_id', $context->agencyId)
            ->where('gallery_id', $context->galleryId)
            ->where('subject_id', $context->subjectId)
            ->where('grant_id', $context->authorizationId)
            ->where('fenced_lifecycle_generation', $context->lifecycleGeneration)
            ->where('scope', 'subject_erasure')
            ->where('id', $deletionId)
            ->first();

        if ($record === null) {
            throw new BiometricAuthorizationException('Biometric erasure status was not found for this gallery authorization.');
        }

        return new DeletionStatusResult(
            providerCollectionId: null,
            phase: DeletionPhase::from((string) $record->phase),
            collectionStatus: 'not_applicable',
            verifiedZero: (bool) $record->verified_zero,
            attempts: (int) $record->attempts,
            deletionClass: 'subject_erasure',
            workflowId: $record->external_workflow_id,
            workflowStatus: (string) $record->phase,
            scope: (string) $record->scope,
            deletionId: (string) $record->id,
            failureCode: $record->failure_code,
        );
    }
}
