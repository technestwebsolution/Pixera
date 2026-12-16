<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Services\Providers;

use App\Modules\FaceRecognition\Contracts\FaceCollectionRepository;
use App\Modules\FaceRecognition\Contracts\FaceRecognitionProvider;
use App\Modules\FaceRecognition\DTOs\DeletionAck;
use App\Modules\FaceRecognition\DTOs\DeletionStatusResult;
use App\Modules\FaceRecognition\DTOs\DeletionWorkflowAck;
use App\Modules\FaceRecognition\DTOs\FaceDetectionResult;
use App\Modules\FaceRecognition\DTOs\FaceMatchCandidate;
use App\Modules\FaceRecognition\DTOs\FaceSearchProviderResult;
use App\Modules\FaceRecognition\DTOs\IndexPhotoResult;
use App\Modules\FaceRecognition\DTOs\PrivateSelfieInput;
use App\Modules\FaceRecognition\DTOs\ProviderCollectionKey;
use App\Modules\FaceRecognition\DTOs\ProviderCollectionRef;
use App\Modules\FaceRecognition\DTOs\ProviderPhotoInput;
use App\Modules\FaceRecognition\DTOs\ProviderUsageSnapshot;
use App\Modules\FaceRecognition\Enums\DeletionMode;
use App\Modules\FaceRecognition\Enums\DeletionPhase;
use App\Modules\FaceRecognition\Enums\FaceSearchReason;
use App\Modules\FaceRecognition\Exceptions\FaceProviderException;

/** Deterministic test and local demo provider. Never contacts an external recognition service. */
final class FakeFaceRecognitionAdapter implements FaceRecognitionProvider
{
    /** @var array<string, ProviderCollectionRef> */
    private array $collections = [];

    /** @var array<string, array<string, IndexPhotoResult>> */
    private array $indexedPhotos = [];

    /** @var array<string, array{fingerprint: string, result: IndexPhotoResult}> */
    private array $idempotentIndexCalls = [];

    /** @var array<string, array{fingerprint: string, result: FaceDetectionResult}> */
    private array $idempotentDetectionCalls = [];

    /** @var array<string, list<FaceMatchCandidate>> */
    private array $seededSelfieMatches = [];

    /** @var array<string, FaceSearchReason> */
    private array $seededFailureReason = [];

    /** @var array<string, FaceSearchReason> */
    private array $seededReasonBySubject = [];

    /** @var array<string, DeletionStatusResult> */
    private array $deletionStatuses = [];

    private int $creditsRemaining = 100000;

    private int $creditsUsed = 0;

    private int $operations = 0;

    public ?FaceProviderException $forcedFailure = null;

    public function __construct(private readonly ?FaceCollectionRepository $localCollections = null) {}

    /** @param  list<FaceMatchCandidate>  $matches */
    public function seedSelfieOutcome(string $collectionId, string $subjectId, array $matches, FaceSearchReason $reason = FaceSearchReason::Matched): void
    {
        $key = $collectionId.'|'.$subjectId;
        $this->seededSelfieMatches[$key] = $matches;
        $this->seededFailureReason[$key] = $reason;
        $this->seededReasonBySubject[$subjectId] = $reason;
    }

    public function setCreditsRemaining(int $credits): void
    {
        $this->creditsRemaining = max(0, $credits);
    }

    public function providerName(): string
    {
        return 'fake';
    }

    public function healthCheck(): bool
    {
        return $this->forcedFailure === null;
    }

    public function ensureCollection(ProviderCollectionKey $key): ProviderCollectionRef
    {
        $this->throwIfForcedFailure();
        if (! isset($this->collections[$key->externalCollectionId])) {
            $this->collections[$key->externalCollectionId] = new ProviderCollectionRef(
                provider: $this->providerName(),
                externalCollectionId: $key->externalCollectionId,
                status: 'active',
                faceCount: 0,
                photoCount: 0,
                agencyId: $key->agencyId,
                galleryId: $key->galleryId,
                providerAccountNamespace: 'fake-default',
                indexGeneration: $key->indexGeneration,
            );
        }

        return $this->collections[$key->externalCollectionId];
    }

    public function getCollection(ProviderCollectionKey $key): ?ProviderCollectionRef
    {
        $this->throwIfForcedFailure();

        return $this->collections[$key->externalCollectionId] ?? null;
    }

    /** A local HTTP request and its queue worker do not share the in-memory fake. */
    private function assertCollectionAvailable(ProviderCollectionRef $collection, string $agencyId, string $galleryId): void
    {
        if (isset($this->collections[$collection->externalCollectionId])) {
            return;
        }

        if ($this->localCollections === null || $collection->provider !== 'fake'
            || $collection->providerAccountNamespace !== 'fake-default'
            || $collection->agencyId !== $agencyId || $collection->galleryId !== $galleryId) {
            throw FaceProviderException::notFound('Collection does not exist.');
        }

        $active = $this->localCollections->findActiveCollection($agencyId, $galleryId, 'fake', 'fake-default');
        if ($active === null || $active->status !== 'active' || $active->deletion_phase !== 'not_deleting'
            || $active->provider_verified_at === null || $active->external_collection_id !== $collection->externalCollectionId
            || (int) $active->index_generation !== $collection->indexGeneration) {
            throw FaceProviderException::notFound('Collection does not exist.');
        }
    }

    public function indexPhoto(ProviderCollectionRef $collection, ProviderPhotoInput $photo, string $idempotencyKey): IndexPhotoResult
    {
        $this->throwIfForcedFailure();
        $this->assertCollectionAvailable($collection, $photo->agencyId, $photo->galleryId);

        $fingerprint = $collection->externalCollectionId.'|'.$photo->providerPhotoId;
        if (isset($this->idempotentIndexCalls[$idempotencyKey])) {
            $prior = $this->idempotentIndexCalls[$idempotencyKey];
            if ($prior['fingerprint'] !== $fingerprint) {
                throw FaceProviderException::conflict('Idempotency key was reused for a different photo or collection.', 'duplicate_request_conflict');
            }

            // Replay under identical key & payload never triggers duplicate logical charges.
            return $prior['result'];
        }

        $this->chargeCredits(93);

        $result = new IndexPhotoResult(
            providerCollectionId: $collection->externalCollectionId,
            providerPhotoId: $photo->providerPhotoId,
            detectedFaceCount: 1,
            indexedFaceCount: 1,
            rejectedFaceCount: 0,
            faces: [['faceIndex' => 0, 'pointId' => 'fake-pt-'.substr(sha1($photo->providerPhotoId), 0, 12), 'detScore' => 0.99]],
            modelVersion: 'fake-v1',
            creditsRemaining: $this->creditsRemaining,
        );
        $this->indexedPhotos[$collection->externalCollectionId][$photo->providerPhotoId] = $result;
        $this->idempotentIndexCalls[$idempotencyKey] = ['fingerprint' => $fingerprint, 'result' => $result];

        return $result;
    }

    public function searchBySelfie(
        ProviderCollectionRef $collection,
        PrivateSelfieInput $selfie,
        float $threshold,
        int $limit,
        string $idempotencyKey,
    ): FaceSearchProviderResult {
        $this->throwIfForcedFailure();
        $this->assertCollectionAvailable($collection, $selfie->agencyId, $selfie->galleryId);
        $this->chargeCredits(93);

        $key = $collection->externalCollectionId.'|'.$selfie->subjectId;
        $reason = $this->seededFailureReason[$key] ?? FaceSearchReason::NoMatch;
        if (in_array($reason, [FaceSearchReason::NoFace, FaceSearchReason::LowQualitySelfie, FaceSearchReason::MultiFace], true)) {
            return new FaceSearchProviderResult(
                providerCollectionId: $collection->externalCollectionId,
                matches: [],
                reason: $reason,
                modelVersion: 'fake-v1',
                creditsRemaining: $this->creditsRemaining,
                truncated: false,
            );
        }

        $rawMatches = $this->seededSelfieMatches[$key] ?? [];
        $filtered = array_values(array_filter(
            $rawMatches,
            fn (FaceMatchCandidate $candidate): bool => $candidate->similarityScore >= $threshold
                && isset($this->indexedPhotos[$collection->externalCollectionId][$candidate->providerPhotoId]),
        ));
        $limited = array_slice($filtered, 0, $limit);

        return new FaceSearchProviderResult(
            providerCollectionId: $collection->externalCollectionId,
            matches: $limited,
            reason: $limited === [] ? ($reason === FaceSearchReason::Matched ? FaceSearchReason::NoMatch : $reason) : FaceSearchReason::Matched,
            modelVersion: 'fake-v1',
            creditsRemaining: $this->creditsRemaining,
            truncated: count($filtered) > $limit,
        );
    }

    public function detectFaces(PrivateSelfieInput $selfie, string $idempotencyKey): FaceDetectionResult
    {
        $this->throwIfForcedFailure();
        if (trim($idempotencyKey) === '') {
            throw FaceProviderException::invalidInput('Detection idempotency key cannot be empty.');
        }

        $checksum = is_file($selfie->localFilePath()) ? (hash_file('sha256', $selfie->localFilePath()) ?: '') : '';
        $fingerprint = implode('|', [$selfie->agencyId, $selfie->galleryId, $selfie->subjectId, $checksum]);
        if (isset($this->idempotentDetectionCalls[$idempotencyKey])) {
            $prior = $this->idempotentDetectionCalls[$idempotencyKey];
            if ($prior['fingerprint'] !== $fingerprint) {
                throw FaceProviderException::conflict('Detection idempotency key was reused for a different selfie.', 'duplicate_request_conflict');
            }

            return $prior['result'];
        }

        $this->chargeCredits(93);
        $reason = $this->seededReasonBySubject[$selfie->subjectId] ?? FaceSearchReason::NoMatch;
        [$detected, $gated] = match ($reason) {
            FaceSearchReason::NoFace => [0, 0],
            FaceSearchReason::LowQualitySelfie => [1, 0],
            FaceSearchReason::MultiFace => [2, 2],
            default => [1, 1],
        };
        $result = new FaceDetectionResult(
            detectedFaceCount: $detected,
            gatedFaceCount: $gated,
            creditsRemaining: $this->creditsRemaining,
        );
        $this->idempotentDetectionCalls[$idempotencyKey] = ['fingerprint' => $fingerprint, 'result' => $result];

        return $result;
    }

    public function deletePhoto(ProviderCollectionRef $collection, string $providerPhotoId, DeletionMode $mode = DeletionMode::Compliance): DeletionAck
    {
        $this->throwIfForcedFailure();
        $found = isset($this->indexedPhotos[$collection->externalCollectionId][$providerPhotoId]);
        unset($this->indexedPhotos[$collection->externalCollectionId][$providerPhotoId]);
        $soft = $mode === DeletionMode::Soft;

        return new DeletionAck(
            deleted: true,
            providerCollectionId: $collection->externalCollectionId,
            providerPhotoId: $providerPhotoId,
            mode: $soft ? 'soft' : 'immediate',
            restorable: $soft && $found,
            found: $found,
        );
    }

    public function deleteCollection(ProviderCollectionRef $collection, DeletionMode $mode = DeletionMode::Compliance): DeletionWorkflowAck
    {
        $this->throwIfForcedFailure();
        unset($this->collections[$collection->externalCollectionId], $this->indexedPhotos[$collection->externalCollectionId]);
        $soft = $mode === DeletionMode::Soft;

        $this->deletionStatuses[$collection->externalCollectionId] = new DeletionStatusResult(
            providerCollectionId: $collection->externalCollectionId,
            phase: DeletionPhase::Completed,
            collectionStatus: 'deleted',
            verifiedZero: true,
            attempts: 1,
            deletionClass: $mode === DeletionMode::Compliance ? 'compliance' : 'product',
            workflowId: 'fake-del-'.substr(sha1($collection->externalCollectionId), 0, 12),
            workflowStatus: 'completed',
        );

        return new DeletionWorkflowAck(
            providerCollectionId: $collection->externalCollectionId,
            status: $soft ? 'deletion_pending' : 'deleting',
            mode: $soft ? 'soft' : 'immediate',
            restorable: $soft,
            workflowId: $this->deletionStatuses[$collection->externalCollectionId]->workflowId,
        );
    }

    public function collectionDeletionStatus(ProviderCollectionRef $collection): DeletionStatusResult
    {
        $this->throwIfForcedFailure();

        return $this->deletionStatuses[$collection->externalCollectionId] ?? new DeletionStatusResult(
            providerCollectionId: $collection->externalCollectionId,
            phase: DeletionPhase::NotDeleting,
            collectionStatus: 'active',
            verifiedZero: false,
            attempts: 0,
        );
    }

    public function usageAndBalance(): ProviderUsageSnapshot
    {
        $this->throwIfForcedFailure();

        return new ProviderUsageSnapshot(
            provider: $this->providerName(),
            creditsRemaining: $this->creditsRemaining,
            currency: 'USD',
            totalOperations: $this->operations,
            totalCreditsUsed: $this->creditsUsed,
        );
    }

    private function chargeCredits(int $credits): void
    {
        if ($this->creditsRemaining < $credits) {
            throw FaceProviderException::insufficientCredits();
        }
        $this->creditsRemaining -= $credits;
        $this->creditsUsed += $credits;
        $this->operations++;
    }

    private function throwIfForcedFailure(): void
    {
        if ($this->forcedFailure !== null) {
            throw $this->forcedFailure;
        }
    }
}
