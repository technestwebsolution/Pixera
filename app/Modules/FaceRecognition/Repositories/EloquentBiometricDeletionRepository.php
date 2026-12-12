<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Repositories;

use App\Modules\FaceRecognition\Contracts\BiometricDeletionRepository;
use App\Modules\FaceRecognition\Contracts\BiometricTempCleanup;
use App\Modules\FaceRecognition\Enums\DeletionMode;
use App\Modules\FaceRecognition\Enums\DeletionPhase;
use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;
use App\Modules\FaceRecognition\Models\BiometricConsent;
use App\Modules\FaceRecognition\Models\BiometricDeletionRecord;
use App\Modules\FaceRecognition\Models\FaceAssetIndexState;
use App\Modules\FaceRecognition\Models\FaceCollection;
use App\Modules\FaceRecognition\Models\FaceSearchSession;
use App\Modules\FaceRecognition\Models\TemporarySelfie;
use App\Modules\MediaAndGalleries\DTOs\GalleryAccessContext;
use App\Modules\MediaAndGalleries\Models\GalleryGrant;
use App\Modules\MediaAndGalleries\Models\GallerySubject;
use App\Modules\MediaAndGalleries\Support\MediaDatabase as DB;

final class EloquentBiometricDeletionRepository implements BiometricDeletionRepository
{
    public function __construct(
        private readonly ?BiometricTempCleanup $cleanup = null,
    ) {}

    public function requestSubjectErasure(
        GalleryAccessContext $context,
        DeletionMode $mode = DeletionMode::Immediate,
    ): BiometricDeletionRecord {
        $deletion = DB::transaction(function () use ($context, $mode): BiometricDeletionRecord {
            $now = now();

            $subject = GallerySubject::query()
                ->where('agency_id', $context->agencyId)
                ->where('gallery_id', $context->galleryId)
                ->where('id', $context->subjectId)
                ->first();

            if ($subject === null) {
                throw new BiometricAuthorizationException('Target gallery subject does not exist for erasure.');
            }

            BiometricConsent::query()
                ->where('agency_id', $context->agencyId)
                ->where('gallery_id', $context->galleryId)
                ->where('subject_id', $context->subjectId)
                ->whereIn('status', ['granted', 'withdrawn'])
                ->update([
                    'status' => 'erased',
                    'withdrawn_at' => $now,
                    'updated_at' => $now,
                ]);

            TemporarySelfie::query()
                ->where('agency_id', $context->agencyId)
                ->where('gallery_id', $context->galleryId)
                ->where('subject_id', $context->subjectId)
                ->whereIn('status', ['staged', 'consumed'])
                ->update([
                    'status' => 'purged',
                    'physical_cleanup_status' => 'deletion_requested',
                    'purged_at' => $now,
                    'updated_at' => $now,
                ]);

            FaceSearchSession::query()
                ->where('agency_id', $context->agencyId)
                ->where('gallery_id', $context->galleryId)
                ->where('subject_id', $context->subjectId)
                ->whereNotIn('status', ['cancelled', 'expired'])
                ->update([
                    'status' => 'cancelled',
                    'updated_at' => $now,
                ]);

            GalleryGrant::query()
                ->where('agency_id', $context->agencyId)
                ->where('gallery_id', $context->galleryId)
                ->where('subject_id', $context->subjectId)
                ->whereNull('revoked_at')
                ->update([
                    'revoked_at' => $now,
                    'updated_at' => $now,
                ]);

            $subject->forceFill([
                'status' => 'erased',
                'lifecycle_generation' => ((int) $subject->lifecycle_generation) + 1,
            ])->save();

            return BiometricDeletionRecord::query()->create([
                'agency_id' => $context->agencyId,
                'gallery_id' => $context->galleryId,
                'subject_id' => $context->subjectId,
                'grant_id' => $context->authorizationId,
                'collection_id' => null,
                'scope' => 'subject_erasure',
                'deletion_mode' => $mode->value,
                'phase' => DeletionPhase::DeletionPending->value,
                'fenced_lifecycle_generation' => $context->lifecycleGeneration,
                'fenced_index_generation' => null,
                'attempts' => 1,
                'verified_zero' => false,
                'requested_at' => $now,
            ]);
        });

        try {
            $this->cleanup?->purgeSubjectSelfies($context->agencyId, $context->galleryId, $context->subjectId);
        } catch (\Throwable) {
            // Tombstone and generation fencing already committed fail-closed.
        }

        return $deletion;
    }

    public function requestCollectionErasure(
        string $agencyId,
        string $galleryId,
        string $collectionId,
        DeletionMode $mode = DeletionMode::Immediate,
    ): BiometricDeletionRecord {
        return DB::transaction(function () use ($agencyId, $galleryId, $collectionId, $mode): BiometricDeletionRecord {
            $now = now();

            $collection = FaceCollection::query()
                ->where('agency_id', $agencyId)
                ->where('gallery_id', $galleryId)
                ->where('id', $collectionId)
                ->first();

            if ($collection === null) {
                throw new BiometricAuthorizationException('Face collection does not exist in target gallery.');
            }

            $collection->forceFill([
                'status' => 'deleting',
                'deletion_phase' => DeletionPhase::Deleting->value,
                'deletion_mode' => $mode->value,
            ])->save();

            FaceAssetIndexState::query()
                ->where('agency_id', $agencyId)
                ->where('gallery_id', $galleryId)
                ->where('collection_id', $collection->id)
                ->where('status', '!=', 'deleted')
                ->update([
                    'status' => 'deleted',
                    'updated_at' => $now,
                ]);

            FaceSearchSession::query()
                ->where('agency_id', $agencyId)
                ->where('gallery_id', $galleryId)
                ->where('collection_id', $collection->id)
                ->whereNotIn('status', ['cancelled', 'expired'])
                ->update([
                    'status' => 'cancelled',
                    'updated_at' => $now,
                ]);

            $maxSubjectGen = (int) (GallerySubject::query()
                ->where('agency_id', $agencyId)
                ->where('gallery_id', $galleryId)
                ->max('lifecycle_generation') ?? 1);

            return BiometricDeletionRecord::query()->create([
                'agency_id' => $agencyId,
                'gallery_id' => $galleryId,
                'subject_id' => null,
                'grant_id' => null,
                'collection_id' => $collection->id,
                'scope' => 'collection_erasure',
                'deletion_mode' => $mode->value,
                'phase' => DeletionPhase::Deleting->value,
                'fenced_lifecycle_generation' => max(1, $maxSubjectGen),
                'fenced_index_generation' => (int) $collection->index_generation,
                'attempts' => 1,
                'verified_zero' => false,
                'requested_at' => $now,
            ]);
        });
    }

    public function markVerifiedZero(
        string $agencyId,
        string $deletionId,
        ?string $externalWorkflowId = null,
    ): BiometricDeletionRecord {
        return DB::transaction(function () use ($agencyId, $deletionId, $externalWorkflowId): BiometricDeletionRecord {
            $now = now();

            $record = BiometricDeletionRecord::query()
                ->where('agency_id', $agencyId)
                ->where('id', $deletionId)
                ->first();

            if ($record === null) {
                throw new BiometricAuthorizationException('Biometric deletion record was not found.');
            }

            $record->forceFill([
                'phase' => DeletionPhase::Completed->value,
                'verified_zero' => true,
                'external_workflow_id' => $externalWorkflowId ?? $record->external_workflow_id,
                'failure_code' => null,
                'completed_at' => $now,
            ])->save();

            if ($record->collection_id !== null) {
                FaceCollection::query()
                    ->where('agency_id', $agencyId)
                    ->where('id', $record->collection_id)
                    ->update([
                        'status' => 'deleted',
                        'deletion_phase' => DeletionPhase::Completed->value,
                        'indexed_photo_count' => 0,
                        'last_verified_zero_at' => $now,
                        'updated_at' => $now,
                    ]);
            }

            return $record->fresh();
        });
    }

    public function transitionPhase(
        string $agencyId,
        string $deletionId,
        DeletionPhase $phase,
        ?string $failureCode = null,
    ): BiometricDeletionRecord {
        $record = BiometricDeletionRecord::query()
            ->where('agency_id', $agencyId)
            ->where('id', $deletionId)
            ->first();

        if ($record === null) {
            throw new BiometricAuthorizationException('Biometric deletion record was not found.');
        }

        $record->forceFill([
            'phase' => $phase->value,
            'attempts' => ((int) $record->attempts) + 1,
            'failure_code' => $failureCode,
            'completed_at' => $phase === DeletionPhase::Completed ? now() : $record->completed_at,
        ])->save();

        return $record->fresh();
    }
}
