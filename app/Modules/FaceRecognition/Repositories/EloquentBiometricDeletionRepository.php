<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Repositories;

use App\Modules\FaceRecognition\Contracts\BiometricDeletionRepository;
use App\Modules\FaceRecognition\Contracts\BiometricTempCleanup;
use App\Modules\FaceRecognition\DTOs\DeletionStatusResult;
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
                ->lockForUpdate()
                ->first();

            if ($subject === null) {
                throw new BiometricAuthorizationException('Target gallery subject does not exist for erasure.');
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
                return $existing;
            }

            $grant = GalleryGrant::query()
                ->where('agency_id', $context->agencyId)
                ->where('gallery_id', $context->galleryId)
                ->where('subject_id', $context->subjectId)
                ->whereKey($context->authorizationId)
                ->lockForUpdate()->first();
            if ($grant === null || $grant->revoked_at !== null || $grant->expires_at?->isPast()
                || $subject->status !== 'active' || $subject->lifecycle_generation !== $context->lifecycleGeneration
                || $grant->lifecycle_generation !== $context->lifecycleGeneration) {
                throw new BiometricAuthorizationException('Gallery authorization is no longer current.');
            }

            BiometricConsent::query()
                ->where('agency_id', $context->agencyId)
                ->where('gallery_id', $context->galleryId)
                ->where('subject_id', $context->subjectId)
                ->where('grant_id', $context->authorizationId)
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
                ->where('grant_id', $context->authorizationId)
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
                ->where('grant_id', $context->authorizationId)
                ->whereNotIn('status', ['cancelled', 'expired'])
                ->update([
                    'status' => 'cancelled',
                    'updated_at' => $now,
                ]);

            $grant->forceFill(['revoked_at' => $now])->save();
            $otherGrant = GalleryGrant::query()
                ->where('agency_id', $context->agencyId)
                ->where('gallery_id', $context->galleryId)
                ->where('subject_id', $context->subjectId)
                ->whereNull('revoked_at')
                ->exists();
            if (! $otherGrant) {
                $subject->forceFill([
                    'status' => 'erased',
                    'lifecycle_generation' => ((int) $subject->lifecycle_generation) + 1,
                ])->save();
            }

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
            $this->cleanup?->purgeGrantSelfies($context->agencyId, $context->galleryId, $context->subjectId, $context->authorizationId);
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
                ->lockForUpdate()
                ->first();

            if ($collection === null) {
                throw new BiometricAuthorizationException('Face collection does not exist in target gallery.');
            }

            $existing = BiometricDeletionRecord::query()->where('agency_id', $agencyId)
                ->where('gallery_id', $galleryId)->where('collection_id', $collectionId)
                ->where('scope', 'collection_erasure')->where('fenced_index_generation', $collection->index_generation)->first();
            if ($existing !== null) {
                return $existing;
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
        DeletionStatusResult $evidence,
    ): BiometricDeletionRecord {
        if ($evidence->phase !== DeletionPhase::Completed || ! $evidence->verifiedZero
            || $evidence->providerCollectionId === null || $evidence->providerCollectionId === '') {
            throw new BiometricAuthorizationException('Completed provider verification is required.');
        }

        return DB::transaction(function () use ($agencyId, $deletionId, $evidence): BiometricDeletionRecord {
            $record = BiometricDeletionRecord::query()
                ->where('agency_id', $agencyId)->whereKey($deletionId)
                ->where('scope', 'collection_erasure')->whereNotNull('collection_id')
                ->lockForUpdate()->first();

            if ($record === null || ($record->external_workflow_id !== null && $record->external_workflow_id !== $evidence->workflowId)) {
                throw new BiometricAuthorizationException('No matching collection deletion workflow.');
            }

            $collection = FaceCollection::query()
                ->where('agency_id', $agencyId)->where('gallery_id', $record->gallery_id)
                ->whereKey($record->collection_id)->where('index_generation', $record->fenced_index_generation)
                ->where('external_collection_id', $evidence->providerCollectionId)
                ->lockForUpdate()->first();

            if ($collection === null) {
                throw new BiometricAuthorizationException('Deletion evidence belongs to another collection or generation.');
            }
            if ($record->verified_zero && $record->phase === DeletionPhase::Completed->value) {
                return $record;
            }
            if ($collection->status !== 'deleting' || $collection->deletion_phase !== DeletionPhase::Deleting->value
                || ! in_array($record->phase, [DeletionPhase::DeletionPending->value, DeletionPhase::Deleting->value], true)) {
                throw new BiometricAuthorizationException('No pending deletion for this collection.');
            }

            $now = now();
            $record->forceFill([
                'phase' => DeletionPhase::Completed->value,
                'verified_zero' => true,
                'external_workflow_id' => $evidence->workflowId,
                'failure_code' => null,
                'completed_at' => $now,
            ])->save();
            $collection->forceFill([
                'status' => 'deleted',
                'deletion_phase' => DeletionPhase::Completed->value,
                'indexed_photo_count' => 0,
                'last_verified_zero_at' => $now,
            ])->save();

            return $record;
        });
    }

    public function transitionPhase(
        string $agencyId,
        string $deletionId,
        DeletionPhase $phase,
        ?string $failureCode = null,
    ): BiometricDeletionRecord {
        if ($phase === DeletionPhase::Completed) {
            throw new BiometricAuthorizationException('Completion requires verified provider evidence.');
        }

        return DB::transaction(function () use ($agencyId, $deletionId, $phase, $failureCode): BiometricDeletionRecord {
            $record = BiometricDeletionRecord::query()
                ->where('agency_id', $agencyId)->whereKey($deletionId)
                ->where('verified_zero', false)->whereNull('completed_at')
                ->lockForUpdate()->first();

            if ($record === null) {
                throw new BiometricAuthorizationException('Open biometric deletion record was not found.');
            }

            $record->forceFill([
                'phase' => $phase->value,
                'attempts' => ((int) $record->attempts) + 1,
                'failure_code' => $failureCode,
            ])->save();

            return $record;
        });
    }
}
