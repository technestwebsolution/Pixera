<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Services;

use App\Modules\FaceRecognition\Contracts\BiometricExclusionPolicy;
use App\Modules\FaceRecognition\Contracts\FaceCollectionRepository;
use App\Modules\FaceRecognition\Contracts\FaceIndexingRepository;
use App\Modules\FaceRecognition\Contracts\FaceRecognitionProvider;
use App\Modules\FaceRecognition\Contracts\ProviderUsageRepository;
use App\Modules\FaceRecognition\DTOs\FaceIndexingOutcome;
use App\Modules\FaceRecognition\DTOs\PreparedFaceImage;
use App\Modules\FaceRecognition\DTOs\ProviderCollectionRef;
use App\Modules\FaceRecognition\DTOs\ProviderPhotoInput;
use App\Modules\FaceRecognition\Enums\AssetIndexStatus;
use App\Modules\FaceRecognition\Enums\DeletionMode;
use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;
use App\Modules\FaceRecognition\Exceptions\FaceProviderException;
use App\Modules\FaceRecognition\Models\FaceAssetIndexState;
use App\Modules\MediaAndGalleries\Contracts\AuthorizedAssetSource;
use App\Modules\MediaAndGalleries\Exceptions\MediaAccessException;
use Throwable;

/**
 * Coordinates SightRadar photo indexing and photo-level biometric removal inside M06
 * with collection-scoped identities, quota reservation, distributed concurrency permits,
 * and durable ambiguity reconciliation.
 */
final class FaceIndexingService
{
    public function __construct(
        private readonly FaceRecognitionProvider $provider,
        private readonly FaceCollectionManager $collectionManager,
        private readonly FaceCollectionRepository $collections,
        private readonly FaceIndexingRepository $indexing,
        private readonly ProviderUsageRepository $usage,
        private readonly BiometricExclusionPolicy $exclusionPolicy,
        private readonly FaceProviderConcurrencyGovernor $governor,
        private readonly AuthorizedAssetSource $assetSource,
    ) {}

    public function indexPreparedAsset(
        string $agencyId,
        string $galleryId,
        string $assetId,
        int $assetVersion,
        string $operationId,
        PreparedFaceImage $preparedImage,
        ?int $galleryIndexLimit = null,
        ?string $workIntentId = null,
        ?string $workerIdentifier = null,
        bool $useSandboxTestCollection = false,
    ): FaceIndexingOutcome {
        if (config('face_recognition.enabled') !== true) {
            throw FaceProviderException::disabled((string) config('face_recognition.provider', 'fake'));
        }

        app(BiometricApprovalPolicy::class)->assertBiometricExecutionApproved($useSandboxTestCollection);

        $sandboxGuard = app(BoundedSandboxGuard::class);
        $sandboxGuard->assertSandboxScope($agencyId, $galleryId);
        $photoChecksum = is_file($preparedImage->absolutePath) ? (hash_file('sha256', $preparedImage->absolutePath) ?: '') : '';
        $sandboxGuard->assertSyntheticImageAllowed($photoChecksum, $preparedImage->sourceContentChecksum);

        if ($this->exclusionPolicy->isAssetExcludedFromIndexing($agencyId, $galleryId, $assetId, $assetVersion)) {
            $this->indexing->markExcludedOrDeleted($agencyId, $galleryId, $assetId, $assetVersion, AssetIndexStatus::Excluded, 'biometric_excluded');

            return new FaceIndexingOutcome(
                status: AssetIndexStatus::Excluded->value,
                indexStateId: '',
                providerPhotoId: '',
                detectedFaceCount: 0,
                indexedFaceCount: 0,
                rejectedFaceCount: 0,
                creditsUsed: 0,
                estimatedMicroUsd: 0,
                errorCode: 'biometric_excluded',
            );
        }

        $collection = $this->collectionManager->ensureReadyCollection(
            agencyId: $agencyId,
            galleryId: $galleryId,
            useSandboxTestCollection: $useSandboxTestCollection,
        );

        $providerName = $this->provider->providerName();
        $namespace = (string) $collection->provider_account_namespace;
        $externalCollectionId = (string) $collection->external_collection_id;
        $indexGeneration = (int) $collection->index_generation;

        $photoInput = new ProviderPhotoInput(
            agencyId: $agencyId,
            galleryId: $galleryId,
            assetId: $assetId,
            assetVersion: $assetVersion,
            externalCollectionId: $externalCollectionId,
            indexGeneration: $indexGeneration,
            localFilePath: $preparedImage->absolutePath,
            mimeType: $preparedImage->mimeType,
            byteSize: $preparedImage->byteSize,
            maxImageBytes: (int) config('face_recognition.indexing.max_image_bytes', 31457280),
        );

        $idempotencyKey = 'px_idx_'.hash('sha256', implode('|', [
            $agencyId,
            $galleryId,
            (string) $collection->id,
            'g'.$indexGeneration,
            $assetId,
            'v'.$assetVersion,
        ]));

        $this->indexing->markVersionStale($agencyId, $galleryId, $assetId, $assetVersion);

        $state = $this->indexing->upsertIndexState(
            agencyId: $agencyId,
            galleryId: $galleryId,
            collectionId: (string) $collection->id,
            galleryAssetId: $assetId,
            assetVersion: $assetVersion,
            providerPhotoId: $photoInput->providerPhotoId,
            status: AssetIndexStatus::Pending,
            operationId: $operationId,
            idempotencyKey: $idempotencyKey,
        );

        // Terminal or reconciliation states never execute duplicate billable AI calls.
        if (in_array($state->status, [
            AssetIndexStatus::Indexed->value,
            AssetIndexStatus::NoFaces->value,
            AssetIndexStatus::RejectedQuality->value,
            AssetIndexStatus::Deleted->value,
            AssetIndexStatus::Excluded->value,
        ], true)) {
            return new FaceIndexingOutcome(
                status: (string) $state->status,
                indexStateId: (string) $state->id,
                providerPhotoId: (string) $state->provider_photo_id,
                detectedFaceCount: (int) $state->faces_detected_count,
                indexedFaceCount: (int) $state->indexed_face_count,
                rejectedFaceCount: (int) $state->rejected_face_count,
                creditsUsed: 0,
                estimatedMicroUsd: 0,
            );
        }

        if ($state->status === AssetIndexStatus::ReconciliationRequired->value) {
            return new FaceIndexingOutcome(
                status: AssetIndexStatus::ReconciliationRequired->value,
                indexStateId: (string) $state->id,
                providerPhotoId: (string) $state->provider_photo_id,
                detectedFaceCount: (int) $state->faces_detected_count,
                indexedFaceCount: (int) $state->indexed_face_count,
                rejectedFaceCount: (int) $state->rejected_face_count,
                creditsUsed: 0,
                estimatedMicroUsd: 0,
                reconciliationRequired: true,
                errorCode: $state->last_error_code ?? 'reconciliation_required',
            );
        }

        $claimed = $this->indexing->claimForProcessing(
            agencyId: $agencyId,
            indexStateId: (string) $state->id,
            workerIdentifier: $workerIdentifier ?? ('worker:'.gethostname().':'.getmypid()),
            leaseTtlSeconds: (int) config('face_recognition.concurrency.lease_ttl_seconds', 90),
        );

        if ($claimed === null) {
            $refreshed = $state->fresh();
            if ($refreshed !== null && $refreshed->status === AssetIndexStatus::ReconciliationRequired->value) {
                return new FaceIndexingOutcome(
                    status: AssetIndexStatus::ReconciliationRequired->value,
                    indexStateId: (string) $refreshed->id,
                    providerPhotoId: (string) $refreshed->provider_photo_id,
                    detectedFaceCount: (int) $refreshed->faces_detected_count,
                    indexedFaceCount: (int) $refreshed->indexed_face_count,
                    rejectedFaceCount: (int) $refreshed->rejected_face_count,
                    creditsUsed: 0,
                    estimatedMicroUsd: 0,
                    reconciliationRequired: true,
                    errorCode: $refreshed->last_error_code ?? 'expired_dispatched_lease_requires_reconciliation',
                );
            }

            return new FaceIndexingOutcome(
                status: AssetIndexStatus::Processing->value,
                indexStateId: (string) $state->id,
                providerPhotoId: (string) $state->provider_photo_id,
                detectedFaceCount: 0,
                indexedFaceCount: 0,
                rejectedFaceCount: 0,
                creditsUsed: 0,
                estimatedMicroUsd: 0,
                retryable: true,
                errorCode: 'index_state_busy',
            );
        }

        $creditsPerPhoto = max(93, (int) config('face_recognition.indexing.realtime_credits', 93));
        $microUsdPerPhoto = max(1, (int) config('face_recognition.indexing.realtime_micro_usd', 930));
        $pricingVersion = (string) config('face_recognition.indexing.pricing_version', 'sightradar-v1-2026-12');

        $usageLog = null;
        $permit = null;
        $dispatched = false;

        try {
            $this->assertPreTransmitEligibility($agencyId, $galleryId, $assetId, $assetVersion, (string) $claimed->collection_id);

            $usageLog = $this->usage->reserveOperationUsage(
                agencyId: $agencyId,
                galleryId: $galleryId,
                provider: $providerName,
                providerAccountNamespace: $namespace,
                operationType: 'index_photo',
                idempotencyKey: $idempotencyKey,
                estimatedCredits: $creditsPerPhoto,
                estimatedMicroUsd: $microUsdPerPhoto,
                pricingVersion: $pricingVersion,
                galleryIndexLimit: $galleryIndexLimit,
            );

            $permit = $this->governor->acquirePermit(
                provider: $providerName,
                providerAccountNamespace: $namespace,
                pool: 'indexing',
                agencyId: $agencyId,
                workIntentId: $workIntentId,
            );

            $collectionRef = $this->collectionManager->verifyCurrentCollectionRef(
                agencyId: $agencyId,
                galleryId: $galleryId,
                expectedIndexGeneration: $indexGeneration,
                providerAccountNamespace: $namespace,
            );

            // Revalidate asset eligibility & biometric exclusion immediately before external transmission.
            $this->assertPreTransmitEligibility($agencyId, $galleryId, $assetId, $assetVersion, (string) $claimed->collection_id);
            $sandboxGuard->assertSandboxScope(
                $agencyId,
                $galleryId,
                $collectionRef->externalCollectionId,
                $collectionRef->providerAccountNamespace,
            );
            $sandboxGuard->reserveRunBudget(
                operationKind: 'index',
                credits: $creditsPerPhoto,
                agencyId: $agencyId,
                galleryId: $galleryId,
                externalCollectionId: $collectionRef->externalCollectionId,
                providerAccountNamespace: $collectionRef->providerAccountNamespace,
            );

            $this->usage->markOperationDispatched($agencyId, (string) $usageLog->id);
            $dispatched = true;

            $result = $this->provider->indexPhoto($collectionRef, $photoInput, $idempotencyKey);

            // Provider accepted the photo and billed 93 credits regardless of face count;
            // isolate local persistence errors so an already-billed call preserves confirmed usage without retry.
            try {
                $pointIds = array_map(
                    static fn (array $face): string => $face['pointId'],
                    $result->faces,
                );

                $savedState = $this->indexing->markIndexed(
                    agencyId: $agencyId,
                    indexStateId: (string) $claimed->id,
                    facesDetectedCount: $result->detectedFaceCount,
                    providerFaceIds: $pointIds,
                    indexedFaceCount: $result->indexedFaceCount,
                    rejectedFaceCount: $result->rejectedFaceCount,
                    modelVersion: $result->modelVersion,
                    expectedClaimToken: (string) $claimed->claim_token,
                    expectedClaimGeneration: (int) $claimed->claim_generation,
                );

                $this->usage->confirmReservedUsage(
                    agencyId: $agencyId,
                    usageLogId: (string) $usageLog->id,
                    confirmedCredits: $creditsPerPhoto,
                    confirmedMicroUsd: $microUsdPerPhoto,
                    providerCreditsRemaining: $result->creditsRemaining,
                    httpStatusBand: '2xx',
                );

                return new FaceIndexingOutcome(
                    status: (string) $savedState->status,
                    indexStateId: (string) $savedState->id,
                    providerPhotoId: $photoInput->providerPhotoId,
                    detectedFaceCount: (int) $savedState->faces_detected_count,
                    indexedFaceCount: (int) $savedState->indexed_face_count,
                    rejectedFaceCount: (int) $savedState->rejected_face_count,
                    creditsUsed: $creditsPerPhoto,
                    estimatedMicroUsd: $microUsdPerPhoto,
                    httpTelemetry: $result->httpTelemetry,
                );
            } catch (Throwable) {
                $this->safelyMarkReconciliation(
                    agencyId: $agencyId,
                    indexStateId: (string) $claimed->id,
                    usageLogId: (string) $usageLog->id,
                    errorCode: 'local_persistence_failed',
                    statusBand: '2xx',
                    postProviderSuccess: true,
                    claimToken: (string) $claimed->claim_token,
                    claimGeneration: (int) $claimed->claim_generation,
                );

                return new FaceIndexingOutcome(
                    status: AssetIndexStatus::ReconciliationRequired->value,
                    indexStateId: (string) $claimed->id,
                    providerPhotoId: $photoInput->providerPhotoId,
                    detectedFaceCount: $result->detectedFaceCount,
                    indexedFaceCount: $result->indexedFaceCount,
                    rejectedFaceCount: $result->rejectedFaceCount,
                    creditsUsed: $creditsPerPhoto,
                    estimatedMicroUsd: $microUsdPerPhoto,
                    reconciliationRequired: true,
                    errorCode: 'local_persistence_failed',
                );
            }
        } catch (BiometricAuthorizationException|MediaAccessException $e) {
            if ($usageLog !== null && ! $dispatched) {
                try {
                    $this->usage->releaseReservedUsage($agencyId, (string) $usageLog->id, 'blocked');
                } catch (Throwable) {
                }
            }
            try {
                $this->indexing->markFailure(
                    $agencyId,
                    (string) $claimed->id,
                    $e instanceof MediaAccessException ? 'asset_ineligible_for_indexing' : 'authorization_or_quota_blocked',
                    false,
                    (string) $claimed->claim_token,
                    (int) $claimed->claim_generation,
                );
            } catch (BiometricAuthorizationException) {
                // Lease was already reclaimed by another worker; leave active worker state intact.
            }

            return new FaceIndexingOutcome(
                status: AssetIndexStatus::Failed->value,
                indexStateId: (string) $claimed->id,
                providerPhotoId: $photoInput->providerPhotoId,
                detectedFaceCount: 0,
                indexedFaceCount: 0,
                rejectedFaceCount: 0,
                creditsUsed: 0,
                estimatedMicroUsd: 0,
                errorCode: $e->getMessage(),
            );
        } catch (FaceProviderException $e) {
            if ($e->category === 'insufficient_credits' || $e->statusCode === 402) {
                if ($usageLog !== null) {
                    try {
                        $this->usage->releaseReservedUsage($agencyId, (string) $usageLog->id, '402');
                    } catch (Throwable) {
                    }
                }
                try {
                    $this->indexing->markFailure(
                        $agencyId,
                        (string) $claimed->id,
                        'wallet_exhausted',
                        false,
                        (string) $claimed->claim_token,
                        (int) $claimed->claim_generation,
                    );
                } catch (BiometricAuthorizationException) {
                }

                return new FaceIndexingOutcome(
                    status: AssetIndexStatus::Failed->value,
                    indexStateId: (string) $claimed->id,
                    providerPhotoId: $photoInput->providerPhotoId,
                    detectedFaceCount: 0,
                    indexedFaceCount: 0,
                    rejectedFaceCount: 0,
                    creditsUsed: 0,
                    estimatedMicroUsd: 0,
                    walletExhausted: true,
                    errorCode: 'wallet_exhausted',
                );
            }

            if ($e->category === 'malformed_response' || $e->category === 'conflict' || $e->statusCode === 409 || $e->statusCode === 408 || $e->statusCode === 504 || $e->isAmbiguous) {
                $errorCode = $e->isAmbiguous ? 'provider_ambiguous_timeout' : ($e->providerErrorCode ?? $e->category);
                $statusBand = $e->category === 'malformed_response' ? '2xx' : (string) max(408, $e->statusCode);
                if ($usageLog !== null) {
                    $this->safelyMarkReconciliation(
                        agencyId: $agencyId,
                        indexStateId: (string) $claimed->id,
                        usageLogId: (string) $usageLog->id,
                        errorCode: $errorCode,
                        statusBand: $statusBand,
                        postProviderSuccess: false,
                        claimToken: (string) $claimed->claim_token,
                        claimGeneration: (int) $claimed->claim_generation,
                    );
                } else {
                    try {
                        $this->indexing->markFailure(
                            $agencyId,
                            (string) $claimed->id,
                            $errorCode,
                            true,
                            (string) $claimed->claim_token,
                            (int) $claimed->claim_generation,
                        );
                    } catch (BiometricAuthorizationException) {
                    }
                }

                return new FaceIndexingOutcome(
                    status: AssetIndexStatus::ReconciliationRequired->value,
                    indexStateId: (string) $claimed->id,
                    providerPhotoId: $photoInput->providerPhotoId,
                    detectedFaceCount: 0,
                    indexedFaceCount: 0,
                    rejectedFaceCount: 0,
                    creditsUsed: 0,
                    estimatedMicroUsd: 0,
                    reconciliationRequired: true,
                    errorCode: $errorCode,
                );
            }

            if ($usageLog !== null) {
                try {
                    $this->usage->releaseReservedUsage($agencyId, (string) $usageLog->id, (string) max(400, $e->statusCode));
                } catch (Throwable) {
                }
            }
            $isRetryable = $e->category === 'rate_limited' || ($e->statusCode >= 500 && $e->statusCode < 600);
            $errorCode = $e->providerErrorCode ?? $e->category;
            try {
                $this->indexing->markFailure(
                    $agencyId,
                    (string) $claimed->id,
                    $errorCode,
                    false,
                    (string) $claimed->claim_token,
                    (int) $claimed->claim_generation,
                );
            } catch (BiometricAuthorizationException) {
            }

            return new FaceIndexingOutcome(
                status: AssetIndexStatus::Failed->value,
                indexStateId: (string) $claimed->id,
                providerPhotoId: $photoInput->providerPhotoId,
                detectedFaceCount: 0,
                indexedFaceCount: 0,
                rejectedFaceCount: 0,
                creditsUsed: 0,
                estimatedMicroUsd: 0,
                retryable: $isRetryable,
                errorCode: $errorCode,
            );
        } finally {
            if ($permit !== null) {
                $this->governor->releasePermit($permit);
            }
        }
    }

    /**
     * Remove indexed faceprints for an obsolete asset version or excluded/trashed photo.
     * Note: SightRadar deletes at photo granularity (all faces indexed under that provider_photo_id);
     * original Google Drive photographs are never modified or deleted.
     */
    public function removeObsoleteOrExcludedAssetVersion(
        string $agencyId,
        string $galleryId,
        string $assetId,
        int $assetVersion,
        string $reason,
        bool $markExcluded = false,
    ): bool {
        $guard = app(BoundedSandboxGuard::class);
        if (! $guard->permitsPhotoRemoval($agencyId, $galleryId, $assetId, $assetVersion)) {
            return true;
        }

        $targetStatus = $markExcluded ? AssetIndexStatus::Excluded : AssetIndexStatus::Deleted;

        $states = FaceAssetIndexState::query()
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $galleryId)
            ->where('gallery_asset_id', $assetId)
            ->where('asset_version', $assetVersion)
            ->get();

        if ($states->isEmpty()) {
            return true;
        }

        $providerName = $this->provider->providerName();

        foreach ($states as $state) {
            if ($state->status === AssetIndexStatus::Deleted->value || $state->status === AssetIndexStatus::Excluded->value) {
                continue;
            }

            if (in_array($state->status, [
                AssetIndexStatus::Indexed->value,
                AssetIndexStatus::NoFaces->value,
                AssetIndexStatus::RejectedQuality->value,
                AssetIndexStatus::Stale->value,
                AssetIndexStatus::ReconciliationRequired->value,
            ], true)) {
                $collection = $this->collections->findActiveCollection(
                    $agencyId,
                    $galleryId,
                    $providerName,
                    (string) $state->provider_account_namespace,
                );

                if ($collection === null || (string) $collection->id !== (string) $state->collection_id) {
                    return false;
                }
                try {
                    $guard->assertDisposableCollectionOwnershipBeforeCleanup($collection);
                } catch (BiometricAuthorizationException) {
                    return false;
                }

                $permit = $this->governor->acquirePermit($providerName, (string) $collection->provider_account_namespace, 'headroom', $agencyId);

                try {
                    $ref = new ProviderCollectionRef(
                        provider: $providerName,
                        externalCollectionId: (string) $collection->external_collection_id,
                        status: (string) $collection->status,
                        agencyId: $agencyId,
                        galleryId: $galleryId,
                        providerAccountNamespace: (string) $collection->provider_account_namespace,
                        indexGeneration: (int) $collection->index_generation,
                    );

                    try {
                        $ack = $this->provider->deletePhoto($ref, (string) $state->provider_photo_id, DeletionMode::Compliance);
                        if ($ack->restorable || (! $ack->deleted && $ack->found !== false)
                            || $ack->providerPhotoId !== $state->provider_photo_id || $ack->providerCollectionId !== $ref->externalCollectionId) {
                            return false;
                        }
                        $this->usage->recordIdempotentUsage(
                            agencyId: $agencyId,
                            galleryId: $galleryId,
                            provider: $providerName,
                            providerAccountNamespace: (string) $collection->provider_account_namespace,
                            operationType: 'delete_photo',
                            idempotencyKey: 'px_del_'.hash('sha256', $collection->id.'|'.$state->provider_photo_id),
                            creditsUsed: 0,
                            estimatedMicroUsd: 0,
                            httpStatusBand: $ack->deleted ? '2xx' : '404',
                        );
                    } catch (FaceProviderException $e) {
                        if ($e->category !== 'not_found' && $e->statusCode !== 404) {
                            $this->indexing->markFailure($agencyId, (string) $state->id, 'remote_delete_failed', true);

                            return false;
                        }
                    }
                } finally {
                    $this->governor->releasePermit($permit);
                }
            }
        }

        if ($guard->permitsPhotoRemoval($agencyId, $galleryId, $assetId, $assetVersion)) {
            $this->indexing->markExcludedOrDeleted($agencyId, $galleryId, $assetId, $assetVersion, $targetStatus, $reason);
        }

        return true;
    }

    private function safelyMarkReconciliation(
        string $agencyId,
        string $indexStateId,
        string $usageLogId,
        string $errorCode,
        string $statusBand,
        bool $postProviderSuccess = false,
        ?string $claimToken = null,
        ?int $claimGeneration = null,
    ): void {
        try {
            if ($postProviderSuccess) {
                $this->usage->markPostProviderPersistenceFailed($agencyId, $usageLogId, $statusBand);
            } else {
                $this->usage->markUsageAmbiguous($agencyId, $usageLogId, $statusBand);
            }
        } catch (Throwable) {
            // Best-effort status transition; index state flag remains durable reconciliation marker.
        }

        try {
            $this->indexing->markFailure(
                $agencyId,
                $indexStateId,
                $errorCode,
                true,
                $claimToken,
                $claimGeneration,
            );
        } catch (Throwable) {
            // Preserve claimed row or defer when superseded by another worker generation.
        }
    }

    private function assertPreTransmitEligibility(string $agencyId, string $galleryId, string $assetId, int $assetVersion, ?string $collectionId = null): void
    {
        if ($this->exclusionPolicy->isAssetExcludedFromIndexing($agencyId, $galleryId, $assetId, $assetVersion, $collectionId)) {
            throw new BiometricAuthorizationException('Asset was excluded from biometric indexing.');
        }
        $this->assetSource->assertAssetEligibleForBiometricIndexing($agencyId, $galleryId, $assetId, $assetVersion);
    }
}
