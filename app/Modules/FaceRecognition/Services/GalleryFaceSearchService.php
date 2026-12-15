<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Services;

use App\Modules\FaceRecognition\Contracts\ConsentLifecycle;
use App\Modules\FaceRecognition\Contracts\FaceCollectionRepository;
use App\Modules\FaceRecognition\Contracts\FaceIndexingRepository;
use App\Modules\FaceRecognition\Contracts\FaceRecognitionProvider;
use App\Modules\FaceRecognition\Contracts\FaceSearchSessionRepository;
use App\Modules\FaceRecognition\Contracts\GalleryFaceSearch;
use App\Modules\FaceRecognition\Contracts\ProviderUsageRepository;
use App\Modules\FaceRecognition\DTOs\DeduplicatedSearchPage;
use App\Modules\FaceRecognition\DTOs\PrivateSelfieInput;
use App\Modules\FaceRecognition\DTOs\ProviderCollectionRef;
use App\Modules\FaceRecognition\DTOs\SearchExecutionClaim;
use App\Modules\FaceRecognition\Enums\FaceSearchReason;
use App\Modules\FaceRecognition\Enums\FaceSearchStatus;
use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;
use App\Modules\FaceRecognition\Exceptions\FaceProviderException;
use App\Modules\FaceRecognition\Exceptions\SearchInFlightException;
use App\Modules\FaceRecognition\Exceptions\SearchReconciliationRequiredException;
use App\Modules\FaceRecognition\Models\FaceCollection;
use App\Modules\FaceRecognition\Models\FaceSearchSession;
use App\Modules\FaceRecognition\Models\TemporarySelfie;
use App\Modules\MediaAndGalleries\Contracts\GalleryAccess;
use App\Modules\MediaAndGalleries\DTOs\GalleryAccessContext;
use App\Modules\MediaAndGalleries\Enums\GalleryAccessMode;
use App\Modules\MediaAndGalleries\Exceptions\MediaAccessException;
use Illuminate\Http\UploadedFile;
use Throwable;

/**
 * Orchestrates latency-sensitive guest selfie search against SightRadar (`POST /v1/collections/{id}/search`)
 * with 93-credit idempotent billing, bounded 6-slot search capacity, late-withdrawal fencing,
 * deterministic deduplication, and verified physical selfie cleanup.
 */
final class GalleryFaceSearchService implements GalleryFaceSearch
{
    public function __construct(
        private readonly FaceRecognitionProvider $provider,
        private readonly FaceCollectionRepository $collections,
        private readonly FaceSearchSessionRepository $searches,
        private readonly FaceIndexingRepository $indexing,
        private readonly ProviderUsageRepository $usage,
        private readonly ConsentLifecycle $consents,
        private readonly GalleryAccess $galleryAccess,
        private readonly FaceProviderConcurrencyGovernor $governor,
        private readonly SelfiePreparationService $selfiePreparer,
        private readonly TemporarySelfieCleanupService $selfieCleanup,
    ) {}

    public function executeGuestSelfieSearch(
        GalleryAccessContext $context,
        UploadedFile $uploadedSelfie,
        string $idempotencyKey,
        float $uploadMs = 0.0,
    ): DeduplicatedSearchPage {
        $totalStart = hrtime(true);

        if (config('face_recognition.enabled') !== true) {
            throw FaceProviderException::disabled((string) config('face_recognition.provider', 'fake'));
        }

        $tAuthStart = hrtime(true);
        $collection = $this->assertEligibleForSearch($context);
        $dbAuthMs = round((hrtime(true) - $tAuthStart) / 1_000_000, 2);

        $prepared = $this->selfiePreparer->prepareUploadedSelfie($context, $uploadedSelfie);
        $selfieModel = $prepared['selfie'];
        $timing = [
            'request_parse_ms' => round($uploadMs, 2),
            'upload_ms' => round($uploadMs, 2),
            'validation_ms' => $prepared['timing']['validation_ms'],
            'image_prep_ms' => $prepared['timing']['image_prep_ms'],
            'selfie_max_edge' => $prepared['timing']['selfie_max_edge'],
            'selfie_jpeg_quality' => $prepared['timing']['selfie_jpeg_quality'],
            'db_auth_ms' => $dbAuthMs,
        ];
        if (isset($prepared['timing']['selfie_benchmark_variant'])) {
            $timing['selfie_benchmark_variant'] = $prepared['timing']['selfie_benchmark_variant'];
        }

        try {
            $selfieDigest = $this->computeSelfieDigest($prepared['input']->localFilePath());
            $claim = $this->searches->claimForSearchExecution(
                context: $context,
                collectionId: (string) $collection->id,
                idempotencyKey: $idempotencyKey,
                selfieDigest: $selfieDigest,
                temporarySelfieId: (string) $selfieModel->id,
                leaseSeconds: (int) config('face_recognition.concurrency.lease_ttl_seconds', 90),
            );

            $defaultPerPage = max(1, min(50, (int) config('face_recognition.search.default_page_size', 20)));

            if ($claim->state === SearchExecutionClaim::STATE_REUSE_COMPLETED) {
                return $this->searches->paginateAuthorizedMatches($context, (string) $claim->session->id, 1, $defaultPerPage);
            }

            if ($claim->state === SearchExecutionClaim::STATE_IN_FLIGHT) {
                throw new SearchInFlightException(
                    'A selfie search for this submission is currently in progress.',
                    (string) $claim->session->id,
                    (string) $claim->session->status,
                );
            }

            if ($claim->state === SearchExecutionClaim::STATE_RECONCILIATION_REQUIRED) {
                throw new SearchReconciliationRequiredException(
                    'Previous search outcome requires reconciliation before retrying.',
                    (string) $claim->session->id,
                    (string) $claim->session->status,
                );
            }

            return $this->runProviderSearchForSession(
                context: $context,
                claim: $claim,
                collection: $collection,
                selfieInput: $prepared['input'],
                temporarySelfieId: (string) $selfieModel->id,
                idempotencyKey: $idempotencyKey,
                timing: $timing,
                totalStartNs: $totalStart,
            );
        } finally {
            $now = now();
            $selfieModel->forceFill([
                'status' => 'purged',
                'physical_cleanup_status' => 'deletion_requested',
                'purged_at' => $now,
            ])->save();
            $this->selfieCleanup->purgeTemporarySelfie($selfieModel);
        }
    }

    public function submitSelfieSearch(GalleryAccessContext $context, PrivateSelfieInput $selfie, string $idempotencyKey): string
    {
        $totalStart = hrtime(true);

        if (config('face_recognition.enabled') !== true) {
            throw FaceProviderException::disabled((string) config('face_recognition.provider', 'fake'));
        }

        $tAuthStart = hrtime(true);
        $collection = $this->assertEligibleForSearch($context);
        $dbAuthMs = round((hrtime(true) - $tAuthStart) / 1_000_000, 2);

        $selfieDigest = $this->computeSelfieDigest($selfie->localFilePath());
        $claim = $this->searches->claimForSearchExecution(
            context: $context,
            collectionId: (string) $collection->id,
            idempotencyKey: $idempotencyKey,
            selfieDigest: $selfieDigest,
            temporarySelfieId: null,
            leaseSeconds: (int) config('face_recognition.concurrency.lease_ttl_seconds', 90),
        );

        if ($claim->state === SearchExecutionClaim::STATE_REUSE_COMPLETED) {
            return (string) $claim->session->id;
        }

        if ($claim->state === SearchExecutionClaim::STATE_IN_FLIGHT) {
            throw new SearchInFlightException(
                'A selfie search for this submission is currently in progress.',
                (string) $claim->session->id,
                (string) $claim->session->status,
            );
        }

        if ($claim->state === SearchExecutionClaim::STATE_RECONCILIATION_REQUIRED) {
            throw new SearchReconciliationRequiredException(
                'Previous search outcome requires reconciliation before retrying.',
                (string) $claim->session->id,
                (string) $claim->session->status,
            );
        }

        $this->runProviderSearchForSession(
            context: $context,
            claim: $claim,
            collection: $collection,
            selfieInput: $selfie,
            temporarySelfieId: null,
            idempotencyKey: $idempotencyKey,
            timing: ['db_auth_ms' => $dbAuthMs],
            totalStartNs: $totalStart,
        );

        return (string) $claim->session->id;
    }

    public function paginateAuthorizedMatches(GalleryAccessContext $context, string $searchId, int $page = 1, int $perPage = 20): DeduplicatedSearchPage
    {
        return $this->searches->paginateAuthorizedMatches($context, $searchId, $page, $perPage);
    }

    /**
     * @param  array<string, mixed>  $timing
     */
    private function runProviderSearchForSession(
        GalleryAccessContext $context,
        SearchExecutionClaim $claim,
        FaceCollection $collection,
        PrivateSelfieInput $selfieInput,
        ?string $temporarySelfieId,
        string $idempotencyKey,
        array $timing,
        int $totalStartNs,
    ): DeduplicatedSearchPage {
        $session = $claim->session;
        $claimToken = (string) $claim->claimToken;
        $claimGeneration = (int) $claim->claimGeneration;
        $providerName = $this->provider->providerName();
        $namespace = (string) $collection->provider_account_namespace;
        $creditsPerSearch = max(93, (int) config('face_recognition.search.direct_search_credits', 93));
        $microUsdPerSearch = max(0, (int) config('face_recognition.search.direct_search_micro_usd', 930));
        $creditsPerDetection = max(93, (int) config('face_recognition.search.selfie_detection_credits', 93));
        $microUsdPerDetection = max(0, (int) config('face_recognition.search.selfie_detection_micro_usd', 930));
        $pricingVersion = (string) config('face_recognition.search.pricing_version', 'sightradar-v1-2026-12');
        $threshold = app(BiometricApprovalPolicy::class)->resolveSearchThreshold();
        $thresholdVersion = (string) config('face_recognition.search.threshold_config_version', 'bench-pending-v1');
        $providerLimit = max(1, min(500, (int) config('face_recognition.search.provider_result_limit', 100)));
        $defaultPerPage = max(1, min(50, (int) config('face_recognition.search.default_page_size', 20)));

        $providerIdempotencyKey = 'px_srch_'.hash('sha256', implode('|', [
            $context->agencyId,
            $context->galleryId,
            $context->subjectId,
            (string) $collection->id,
            'g'.$collection->index_generation,
            $idempotencyKey,
        ]));

        $usageLog = null;
        $detectionUsageLog = null;
        $permit = null;
        $dispatchedToProvider = false;
        $providerSucceededHttp = false;
        $detectionConfirmed = false;
        $runSingleFaceDetection = false;
        $timing['image_prep_bytes'] = $selfieInput->byteSize;

        try {
            $runSingleFaceDetection = app(BiometricApprovalPolicy::class)->shouldRunSingleFaceDetection();
            $sandboxGuard = app(BoundedSandboxGuard::class);
            $sandboxGuard->assertSandboxScope(
                $context->agencyId,
                $context->galleryId,
                (string) $collection->external_collection_id,
                (string) $collection->provider_account_namespace,
            );
            $selfiePath = $selfieInput->localFilePath();
            $selfieChecksum = is_file($selfiePath) ? (hash_file('sha256', $selfiePath) ?: '') : '';
            $sandboxGuard->assertSyntheticImageAllowed($selfieChecksum, $selfieInput->sourceContentChecksum);

            if ($runSingleFaceDetection) {
                $detectionUsageLog = $this->usage->reserveOperationUsage(
                    agencyId: $context->agencyId,
                    galleryId: $context->galleryId,
                    provider: $providerName,
                    providerAccountNamespace: $namespace,
                    operationType: 'search_selfie',
                    idempotencyKey: $providerIdempotencyKey.'-detect',
                    estimatedCredits: $creditsPerDetection,
                    estimatedMicroUsd: $microUsdPerDetection,
                    pricingVersion: $pricingVersion,
                );
                $usageLog = $detectionUsageLog;
            } else {
                $usageLog = $this->usage->reserveOperationUsage(
                    agencyId: $context->agencyId,
                    galleryId: $context->galleryId,
                    provider: $providerName,
                    providerAccountNamespace: $namespace,
                    operationType: 'search_selfie',
                    idempotencyKey: $providerIdempotencyKey,
                    estimatedCredits: $creditsPerSearch,
                    estimatedMicroUsd: $microUsdPerSearch,
                    pricingVersion: $pricingVersion,
                );
            }

            $this->searches->transitionExecutionPhase(
                context: $context,
                searchSessionId: (string) $session->id,
                claimToken: $claimToken,
                claimGeneration: $claimGeneration,
                executionPhase: 'reserved_not_transmitted',
                usageStatus: 'reserved',
            );

            $session->forceFill([
                'threshold_config_version' => $thresholdVersion,
                'threshold_used' => $threshold,
            ])->save();

            $tWaitStart = hrtime(true);
            $permit = $this->governor->acquirePermitWithBoundedWait(
                provider: $providerName,
                providerAccountNamespace: $namespace,
                pool: 'search',
                agencyId: $context->agencyId,
                workIntentId: (string) $session->id,
            );
            $timing['capacity_wait_ms'] = round((hrtime(true) - $tWaitStart) / 1_000_000, 2);

            // Revalidate consent, gallery expiry, grant lifecycle, collection generation, and selfie expiry immediately before dispatching HTTP.
            $this->assertEligibleForSearch($context, (int) $collection->index_generation, requireSearchableFaces: false);
            if ($temporarySelfieId !== null) {
                $stagedSelfie = TemporarySelfie::query()
                    ->where('agency_id', $context->agencyId)
                    ->where('id', $temporarySelfieId)
                    ->where('status', 'staged')
                    ->first();

                if ($stagedSelfie === null || $stagedSelfie->expires_at->lessThanOrEqualTo(now())) {
                    throw new BiometricAuthorizationException('Temporary selfie expired or was purged prior to provider transmission.');
                }
            }

            if ($sandboxGuard->isSandboxEnforced()) {
                $sandboxGuard->assertDisposableCollectionOwnershipBeforeCleanup($collection);
            }
            $sandboxGuard->reserveRunBudget(
                operationKind: 'search',
                credits: $creditsPerSearch + ($runSingleFaceDetection ? $creditsPerDetection : 0),
                agencyId: $context->agencyId,
                galleryId: $context->galleryId,
                externalCollectionId: (string) $collection->external_collection_id,
                providerAccountNamespace: (string) $collection->provider_account_namespace,
            );

            if ($runSingleFaceDetection) {
                $this->usage->markOperationDispatched($context->agencyId, (string) $detectionUsageLog->id);
                $this->searches->transitionExecutionPhase(
                    context: $context,
                    searchSessionId: (string) $session->id,
                    claimToken: $claimToken,
                    claimGeneration: $claimGeneration,
                    executionPhase: 'provider_dispatched',
                    usageStatus: 'reserved',
                );
                $dispatchedToProvider = true;
                $tDetectionStart = hrtime(true);
                $detectionResult = $this->provider->detectFaces(
                    selfie: $selfieInput,
                    idempotencyKey: $providerIdempotencyKey.'-detect',
                );
                $providerSucceededHttp = true;
                $timing['provider_detection_ms'] = round((hrtime(true) - $tDetectionStart) / 1_000_000, 2);
                if ($detectionResult->httpTelemetry !== []) {
                    $timing['provider_detection_http'] = $detectionResult->httpTelemetry;
                }

                try {
                    $this->usage->confirmReservedUsage(
                        agencyId: $context->agencyId,
                        usageLogId: (string) $detectionUsageLog->id,
                        confirmedCredits: $creditsPerDetection,
                        confirmedMicroUsd: $microUsdPerDetection,
                        providerCreditsRemaining: $detectionResult->creditsRemaining,
                        httpStatusBand: '2xx',
                    );
                    $detectionConfirmed = true;
                    $usageLog = null;
                    $dispatchedToProvider = false;
                    $providerSucceededHttp = false;
                } catch (Throwable) {
                    try {
                        $this->usage->markPostProviderPersistenceFailed($context->agencyId, (string) $detectionUsageLog->id, '2xx');
                    } catch (Throwable) {
                    }
                    try {
                        $this->searches->updateSessionFailureState(
                            context: $context,
                            searchSessionId: (string) $session->id,
                            status: FaceSearchStatus::Failed,
                            reason: FaceSearchReason::AmbiguousOutcome,
                            usageStatus: 'ambiguous',
                            timingMetrics: $timing,
                            claimToken: $claimToken,
                            claimGeneration: $claimGeneration,
                            executionPhase: 'detection_success_persistence_failed',
                        );
                    } catch (Throwable) {
                    }

                    throw new SearchReconciliationRequiredException(
                        'Face detection completed, but local usage persistence requires verification.',
                        (string) $session->id,
                        FaceSearchStatus::Failed->value,
                    );
                }

                $detectionFailure = match (true) {
                    $detectionResult->detectedFaceCount === 0 => [FaceSearchStatus::NoFace, FaceSearchReason::NoFace],
                    $detectionResult->detectedFaceCount > 1 => [FaceSearchStatus::MultiFace, FaceSearchReason::MultiFace],
                    $detectionResult->gatedFaceCount !== 1 => [FaceSearchStatus::LowQualitySelfie, FaceSearchReason::LowQualitySelfie],
                    default => null,
                };

                if ($detectionFailure !== null) {
                    [$failureStatus, $failureReason] = $detectionFailure;
                    $timing['total_ms'] = round((hrtime(true) - $totalStartNs) / 1_000_000, 2);
                    try {
                        $this->assertEligibleForSearch($context, (int) $collection->index_generation, requireSearchableFaces: false);
                        $saved = $this->searches->updateSessionFailureState(
                            context: $context,
                            searchSessionId: (string) $session->id,
                            status: $failureStatus,
                            reason: $failureReason,
                            usageStatus: 'confirmed',
                            timingMetrics: $timing,
                            claimToken: $claimToken,
                            claimGeneration: $claimGeneration,
                            executionPhase: 'completed',
                        );

                        return $this->emptyStatusPage($saved, $context, (int) $collection->index_generation, $defaultPerPage, $timing);
                    } catch (BiometricAuthorizationException|MediaAccessException $fenced) {
                        throw $fenced;
                    } catch (Throwable) {
                        try {
                            $this->usage->markPostProviderPersistenceFailed($context->agencyId, (string) $detectionUsageLog->id, '2xx');
                        } catch (Throwable) {
                        }
                        try {
                            $this->searches->updateSessionFailureState(
                                context: $context,
                                searchSessionId: (string) $session->id,
                                status: FaceSearchStatus::Failed,
                                reason: FaceSearchReason::AmbiguousOutcome,
                                usageStatus: 'ambiguous',
                                timingMetrics: $timing,
                                claimToken: $claimToken,
                                claimGeneration: $claimGeneration,
                                executionPhase: 'detection_result_persistence_failed',
                            );
                        } catch (Throwable) {
                        }

                        throw new SearchReconciliationRequiredException(
                            'Face detection completed, but local result persistence requires verification.',
                            (string) $session->id,
                            FaceSearchStatus::Failed->value,
                        );
                    }
                }

                $this->assertEligibleForSearch($context, (int) $collection->index_generation, requireSearchableFaces: false);
                if ($temporarySelfieId !== null) {
                    $stagedSelfie = TemporarySelfie::query()
                        ->where('agency_id', $context->agencyId)
                        ->where('id', $temporarySelfieId)
                        ->where('status', 'staged')
                        ->first();

                    if ($stagedSelfie === null || $stagedSelfie->expires_at->lessThanOrEqualTo(now())) {
                        throw new BiometricAuthorizationException('Temporary selfie expired before provider search.');
                    }
                }

                $this->searches->transitionExecutionPhase(
                    context: $context,
                    searchSessionId: (string) $session->id,
                    claimToken: $claimToken,
                    claimGeneration: $claimGeneration,
                    executionPhase: 'reserved_not_transmitted',
                    usageStatus: 'confirmed',
                );
                $usageLog = $this->usage->reserveOperationUsage(
                    agencyId: $context->agencyId,
                    galleryId: $context->galleryId,
                    provider: $providerName,
                    providerAccountNamespace: $namespace,
                    operationType: 'search_selfie',
                    idempotencyKey: $providerIdempotencyKey,
                    estimatedCredits: $creditsPerSearch,
                    estimatedMicroUsd: $microUsdPerSearch,
                    pricingVersion: $pricingVersion,
                );
                $dispatchedToProvider = false;
                $providerSucceededHttp = false;
            }

            $this->assertEligibleForSearch($context, (int) $collection->index_generation, requireSearchableFaces: false);
            if ($temporarySelfieId !== null) {
                $stagedSelfie = TemporarySelfie::query()
                    ->where('agency_id', $context->agencyId)
                    ->where('id', $temporarySelfieId)
                    ->where('status', 'staged')
                    ->first();

                if ($stagedSelfie === null || $stagedSelfie->expires_at->lessThanOrEqualTo(now())) {
                    throw new BiometricAuthorizationException('Temporary selfie expired or was purged prior to provider search.');
                }
            }

            $this->usage->markOperationDispatched($context->agencyId, (string) $usageLog->id);
            $this->searches->transitionExecutionPhase(
                context: $context,
                searchSessionId: (string) $session->id,
                claimToken: $claimToken,
                claimGeneration: $claimGeneration,
                executionPhase: 'provider_dispatched',
                usageStatus: 'reserved',
            );
            $dispatchedToProvider = true;

            $collectionRef = new ProviderCollectionRef(
                provider: $providerName,
                externalCollectionId: (string) $collection->external_collection_id,
                status: (string) $collection->status,
                faceCount: (int) $collection->indexed_photo_count,
                photoCount: (int) $collection->indexed_photo_count,
                agencyId: $context->agencyId,
                galleryId: $context->galleryId,
                providerAccountNamespace: $namespace,
                indexGeneration: (int) $collection->index_generation,
            );

            $tProviderStart = hrtime(true);
            $providerResult = $this->provider->searchBySelfie(
                collection: $collectionRef,
                selfie: $selfieInput,
                threshold: $threshold,
                limit: $providerLimit,
                idempotencyKey: $providerIdempotencyKey,
            );
            $providerSucceededHttp = true;
            $timing['provider_search_ms'] = round((hrtime(true) - $tProviderStart) / 1_000_000, 2);
            if ($providerResult->httpTelemetry !== []) {
                $timing['provider_http'] = $providerResult->httpTelemetry;
            }

            try {
                $this->usage->confirmReservedUsage(
                    agencyId: $context->agencyId,
                    usageLogId: (string) $usageLog->id,
                    confirmedCredits: $creditsPerSearch,
                    confirmedMicroUsd: $microUsdPerSearch,
                    providerCreditsRemaining: $providerResult->creditsRemaining,
                    httpStatusBand: '2xx',
                );

                // Revalidate consent, gallery expiry, grant lifecycle, and collection generation before publishing results!
                try {
                    $this->assertEligibleForSearch($context, (int) $collection->index_generation, requireSearchableFaces: false);
                } catch (BiometricAuthorizationException|MediaAccessException $fenced) {
                    $timing['total_ms'] = round((hrtime(true) - $totalStartNs) / 1_000_000, 2);
                    $this->searches->updateSessionFailureState(
                        context: $context,
                        searchSessionId: (string) $session->id,
                        status: FaceSearchStatus::Cancelled,
                        reason: FaceSearchReason::NoMatch,
                        usageStatus: 'confirmed',
                        timingMetrics: $timing,
                        claimToken: $claimToken,
                        claimGeneration: $claimGeneration,
                        executionPhase: 'cancelled',
                    );

                    throw $fenced instanceof BiometricAuthorizationException
                        ? $fenced
                        : new BiometricAuthorizationException($fenced->getMessage(), 0, $fenced);
                }

                if ($providerResult->reason === FaceSearchReason::NoFace) {
                    $timing['total_ms'] = round((hrtime(true) - $totalStartNs) / 1_000_000, 2);
                    $saved = $this->searches->updateSessionFailureState(
                        context: $context,
                        searchSessionId: (string) $session->id,
                        status: FaceSearchStatus::NoFace,
                        reason: FaceSearchReason::NoFace,
                        usageStatus: 'confirmed',
                        timingMetrics: $timing,
                        claimToken: $claimToken,
                        claimGeneration: $claimGeneration,
                        executionPhase: 'completed',
                    );

                    return $this->emptyStatusPage($saved, $context, (int) $collection->index_generation, $defaultPerPage, $timing);
                }

                if ($providerResult->reason === FaceSearchReason::LowQualitySelfie) {
                    $timing['total_ms'] = round((hrtime(true) - $totalStartNs) / 1_000_000, 2);
                    $saved = $this->searches->updateSessionFailureState(
                        context: $context,
                        searchSessionId: (string) $session->id,
                        status: FaceSearchStatus::LowQualitySelfie,
                        reason: FaceSearchReason::LowQualitySelfie,
                        usageStatus: 'confirmed',
                        timingMetrics: $timing,
                        claimToken: $claimToken,
                        claimGeneration: $claimGeneration,
                        executionPhase: 'completed',
                    );

                    return $this->emptyStatusPage($saved, $context, (int) $collection->index_generation, $defaultPerPage, $timing);
                }

                if ($providerResult->reason === FaceSearchReason::MultiFace && config('face_recognition.search.reject_multi_face_selfie', true) === true) {
                    $timing['total_ms'] = round((hrtime(true) - $totalStartNs) / 1_000_000, 2);
                    $saved = $this->searches->updateSessionFailureState(
                        context: $context,
                        searchSessionId: (string) $session->id,
                        status: FaceSearchStatus::MultiFace,
                        reason: FaceSearchReason::MultiFace,
                        usageStatus: 'confirmed',
                        timingMetrics: $timing,
                        claimToken: $claimToken,
                        claimGeneration: $claimGeneration,
                        executionPhase: 'completed',
                    );

                    return $this->emptyStatusPage($saved, $context, (int) $collection->index_generation, $defaultPerPage, $timing);
                }

                $thresholdFiltered = [];
                foreach ($providerResult->matches as $candidate) {
                    if (is_finite($candidate->similarityScore)
                        && $candidate->similarityScore >= $threshold
                        && $candidate->similarityScore <= 1.0
                    ) {
                        $thresholdFiltered[] = $candidate;
                    }
                }

                $tMapStart = hrtime(true);
                $completed = $this->searches->completeWithDeduplicatedMatches(
                    context: $context,
                    searchSessionId: (string) $session->id,
                    status: $thresholdFiltered === [] ? FaceSearchStatus::NoMatch : FaceSearchStatus::Succeeded,
                    reason: $thresholdFiltered === [] ? FaceSearchReason::NoMatch : $providerResult->reason,
                    candidates: $thresholdFiltered,
                    modelVersion: $providerResult->modelVersion,
                    thresholdConfigVersion: $thresholdVersion,
                    thresholdUsed: $threshold,
                    usageStatus: 'confirmed',
                    providerTruncated: $providerResult->truncated,
                    timingMetrics: $timing,
                    claimToken: $claimToken,
                    claimGeneration: $claimGeneration,
                );
                $timing['match_mapping_ms'] = round((hrtime(true) - $tMapStart) / 1_000_000, 2);

                $tPersistStart = hrtime(true);
                $page = $this->searches->paginateAuthorizedMatches($context, (string) $completed->id, 1, $defaultPerPage);
                $timing['db_persist_ms'] = round((hrtime(true) - $tPersistStart) / 1_000_000, 2);
                $timing['total_ms'] = round((hrtime(true) - $totalStartNs) / 1_000_000, 2);
                $timing['backend_total_ms'] = $timing['total_ms'];

                $completed->forceFill(['timing_metrics' => $timing])->save();

                return new DeduplicatedSearchPage(
                    items: $page->items,
                    page: $page->page,
                    perPage: $page->perPage,
                    total: $page->total,
                    hasMore: $page->hasMore,
                    searchSessionId: $page->searchSessionId,
                    status: $page->status,
                    reason: $page->reason,
                    modelVersion: $page->modelVersion,
                    thresholdConfigVersion: $page->thresholdConfigVersion,
                    providerTruncated: $page->providerTruncated,
                    indexingInProgress: $page->indexingInProgress,
                    timingMetrics: $timing,
                );
            } catch (BiometricAuthorizationException $authEx) {
                throw $authEx;
            } catch (Throwable $postError) {
                // Provider HTTP 200 already happened: preserve confirmed billable usage and mark reconciliation state.
                try {
                    $this->usage->markPostProviderPersistenceFailed($context->agencyId, (string) $usageLog->id, '2xx');
                } catch (Throwable) {
                }

                try {
                    $this->searches->updateSessionFailureState(
                        context: $context,
                        searchSessionId: (string) $session->id,
                        status: FaceSearchStatus::Failed,
                        reason: FaceSearchReason::AmbiguousOutcome,
                        usageStatus: 'confirmed',
                        timingMetrics: $timing,
                        claimToken: $claimToken,
                        claimGeneration: $claimGeneration,
                        executionPhase: 'provider_success_persistence_failed',
                    );
                } catch (Throwable) {
                }

                throw new SearchReconciliationRequiredException(
                    'Provider search completed, but local result persistence requires verification.',
                    (string) $session->id,
                    FaceSearchStatus::Failed->value,
                );
            }
        } catch (FaceProviderException $e) {
            if ($e->category === 'malformed_response' || $e->category === 'conflict' || $e->statusCode === 409 || $e->statusCode === 408 || $e->statusCode === 504 || $e->isAmbiguous) {
                if ($usageLog !== null) {
                    try {
                        $statusBand = $e->category === 'malformed_response' ? '2xx' : (string) max(408, $e->statusCode);
                        $this->usage->markUsageAmbiguous($context->agencyId, (string) $usageLog->id, $statusBand);
                    } catch (Throwable) {
                    }
                }
                try {
                    $this->searches->updateSessionFailureState(
                        context: $context,
                        searchSessionId: (string) $session->id,
                        status: FaceSearchStatus::Failed,
                        reason: FaceSearchReason::AmbiguousOutcome,
                        usageStatus: 'ambiguous',
                        timingMetrics: $timing,
                        claimToken: $claimToken,
                        claimGeneration: $claimGeneration,
                        executionPhase: 'provider_outcome_unknown',
                    );
                } catch (BiometricAuthorizationException) {
                }
            } else {
                if ($usageLog !== null && ! $providerSucceededHttp) {
                    try {
                        $this->usage->releaseReservedUsage($context->agencyId, (string) $usageLog->id, (string) max(400, $e->statusCode));
                    } catch (Throwable) {
                    }
                }
                try {
                    $this->searches->updateSessionFailureState(
                        context: $context,
                        searchSessionId: (string) $session->id,
                        status: FaceSearchStatus::Failed,
                        reason: FaceSearchReason::NoMatch,
                        usageStatus: $providerSucceededHttp ? 'confirmed' : 'released',
                        timingMetrics: $timing,
                        claimToken: $claimToken,
                        claimGeneration: $claimGeneration,
                        executionPhase: $providerSucceededHttp ? 'provider_success_persistence_failed' : 'confirmed_uncharged_failure',
                    );
                } catch (BiometricAuthorizationException) {
                }
            }

            throw $e;
        } catch (SearchReconciliationRequiredException $e) {
            throw $e;
        } catch (BiometricAuthorizationException|MediaAccessException $e) {
            if ($usageLog !== null && ! $dispatchedToProvider && ! $providerSucceededHttp) {
                try {
                    $this->usage->releaseReservedUsage($context->agencyId, (string) $usageLog->id, 'blocked');
                } catch (Throwable) {
                }
                try {
                    $this->searches->updateSessionFailureState(
                        context: $context,
                        searchSessionId: (string) $session->id,
                        status: FaceSearchStatus::Cancelled,
                        reason: FaceSearchReason::NoMatch,
                        usageStatus: $detectionConfirmed ? 'confirmed' : 'released',
                        timingMetrics: $timing,
                        claimToken: $claimToken,
                        claimGeneration: $claimGeneration,
                        executionPhase: 'cancelled',
                    );
                } catch (BiometricAuthorizationException) {
                }
            } elseif ($detectionConfirmed && $usageLog === null) {
                try {
                    $this->searches->updateSessionFailureState(
                        context: $context,
                        searchSessionId: (string) $session->id,
                        status: FaceSearchStatus::Cancelled,
                        reason: FaceSearchReason::NoMatch,
                        usageStatus: 'confirmed',
                        timingMetrics: $timing,
                        claimToken: $claimToken,
                        claimGeneration: $claimGeneration,
                        executionPhase: 'cancelled_after_detection',
                    );
                } catch (BiometricAuthorizationException) {
                }
            } elseif ($usageLog === null) {
                try {
                    $this->searches->updateSessionFailureState(
                        context: $context,
                        searchSessionId: (string) $session->id,
                        status: FaceSearchStatus::Cancelled,
                        reason: FaceSearchReason::NoMatch,
                        usageStatus: 'not_reserved',
                        timingMetrics: $timing,
                        claimToken: $claimToken,
                        claimGeneration: $claimGeneration,
                        executionPhase: 'cancelled_before_reservation',
                    );
                } catch (BiometricAuthorizationException) {
                }
            }

            throw $e instanceof BiometricAuthorizationException
                ? $e
                : new BiometricAuthorizationException($e->getMessage(), 0, $e);
        } catch (Throwable $e) {
            if ($usageLog !== null && ! $dispatchedToProvider) {
                try {
                    $this->usage->releaseReservedUsage($context->agencyId, (string) $usageLog->id, '500');
                } catch (Throwable) {
                }
                try {
                    $this->searches->updateSessionFailureState(
                        context: $context,
                        searchSessionId: (string) $session->id,
                        status: FaceSearchStatus::Failed,
                        reason: FaceSearchReason::NoMatch,
                        usageStatus: $detectionConfirmed ? 'confirmed' : 'released',
                        timingMetrics: $timing,
                        claimToken: $claimToken,
                        claimGeneration: $claimGeneration,
                        executionPhase: 'confirmed_uncharged_failure',
                    );
                } catch (BiometricAuthorizationException) {
                }
            } elseif ($detectionConfirmed && $usageLog === null) {
                try {
                    $this->searches->updateSessionFailureState(
                        context: $context,
                        searchSessionId: (string) $session->id,
                        status: FaceSearchStatus::Failed,
                        reason: FaceSearchReason::NoMatch,
                        usageStatus: 'confirmed',
                        timingMetrics: $timing,
                        claimToken: $claimToken,
                        claimGeneration: $claimGeneration,
                        executionPhase: 'failed_after_detection',
                    );
                } catch (BiometricAuthorizationException) {
                }
            } elseif ($usageLog === null) {
                try {
                    $this->searches->updateSessionFailureState(
                        context: $context,
                        searchSessionId: (string) $session->id,
                        status: FaceSearchStatus::Failed,
                        reason: FaceSearchReason::NoMatch,
                        usageStatus: 'not_reserved',
                        timingMetrics: $timing,
                        claimToken: $claimToken,
                        claimGeneration: $claimGeneration,
                        executionPhase: 'failed_before_reservation',
                    );
                } catch (BiometricAuthorizationException) {
                }
            }

            throw $e;
        } finally {
            if ($permit !== null) {
                $this->governor->releasePermit($permit);
            }
        }
    }

    private function computeSelfieDigest(string $filePath): string
    {
        $hmacMaterial = (string) config('app.key', '');
        if ($hmacMaterial === '') {
            throw new BiometricAuthorizationException('Application signing configuration is required to digest uploaded selfies.');
        }

        $digest = hash_hmac_file('sha256', $filePath, $hmacMaterial);
        if ($digest === false) {
            throw new BiometricAuthorizationException('Unable to compute selfie payload digest.');
        }

        return $digest;
    }

    private function assertEligibleForSearch(
        GalleryAccessContext $context,
        ?int $expectedIndexGeneration = null,
        bool $requireSearchableFaces = true,
    ): FaceCollection {
        if ($context->accessMode !== GalleryAccessMode::Personalized) {
            throw new BiometricAuthorizationException('Personalized gallery mode is required for selfie search.');
        }

        try {
            $this->galleryAccess->assertSubjectEligible($context);
        } catch (MediaAccessException $e) {
            throw new BiometricAuthorizationException($e->getMessage(), 0, $e);
        }

        app(BiometricApprovalPolicy::class)->assertBiometricExecutionApproved(false);
        app(BiometricApprovalPolicy::class)->shouldRunSingleFaceDetection();
        $this->consents->assertActiveConsent($context);

        $providerName = $this->provider->providerName();
        $namespace = config('face_recognition.execution.mode') === 'bounded-sandbox'
            ? trim((string) config('face_recognition.sandbox.account_namespace', ''))
            : ($providerName === 'fake'
                ? 'fake-default'
                : (trim((string) config('face_recognition.indexing.account_namespace', 'sightradar-default')) ?: 'sightradar-default'));

        $collection = $this->collections->findActiveCollection(
            $context->agencyId,
            $context->galleryId,
            $providerName,
            $namespace,
        );

        if ($collection === null || $collection->status !== 'active' || $collection->deletion_phase !== 'not_deleting') {
            throw new BiometricAuthorizationException('An active recognition collection does not exist for this gallery.');
        }

        if ($expectedIndexGeneration !== null && (int) $collection->index_generation !== $expectedIndexGeneration) {
            throw new BiometricAuthorizationException('Recognition collection index generation was superseded during search.');
        }

        if ($requireSearchableFaces) {
            $counts = $this->indexing->galleryStateCounts($context->agencyId, $context->galleryId, (int) $collection->index_generation);
            if ($counts['indexed'] < 1 || $counts['reconciliation_required'] > 0) {
                throw new BiometricAuthorizationException('No searchable face index is currently available for this gallery.');
            }
        }

        return $collection;
    }

    /**
     * @param  array<string, int|float>  $timing
     */
    private function emptyStatusPage(
        FaceSearchSession $session,
        GalleryAccessContext $context,
        int $indexGeneration,
        int $perPage,
        array $timing,
    ): DeduplicatedSearchPage {
        $counts = $this->indexing->galleryStateCounts($context->agencyId, $context->galleryId, $indexGeneration);

        return new DeduplicatedSearchPage(
            items: [],
            page: 1,
            perPage: $perPage,
            total: 0,
            hasMore: false,
            searchSessionId: (string) $session->id,
            status: (string) $session->status,
            reason: $session->reason,
            modelVersion: $session->model_version,
            thresholdConfigVersion: $session->threshold_config_version,
            providerTruncated: false,
            indexingInProgress: $counts['pending'] > 0 || $counts['processing'] > 0,
            timingMetrics: $timing,
        );
    }
}
