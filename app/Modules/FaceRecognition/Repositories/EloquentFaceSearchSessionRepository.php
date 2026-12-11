<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Repositories;

use App\Modules\FaceRecognition\Contracts\BiometricExclusionPolicy;
use App\Modules\FaceRecognition\Contracts\ConsentLifecycle;
use App\Modules\FaceRecognition\Contracts\FaceCollectionRepository;
use App\Modules\FaceRecognition\Contracts\FaceIndexingRepository;
use App\Modules\FaceRecognition\Contracts\FaceSearchSessionRepository;
use App\Modules\FaceRecognition\Contracts\PersonalizedMatchAuthorizer;
use App\Modules\FaceRecognition\DTOs\DeduplicatedSearchPage;
use App\Modules\FaceRecognition\DTOs\FaceMatchCandidate;
use App\Modules\FaceRecognition\DTOs\FaceSearchSessionContext;
use App\Modules\FaceRecognition\DTOs\IndexedAssetMapping;
use App\Modules\FaceRecognition\DTOs\SearchExecutionClaim;
use App\Modules\FaceRecognition\Enums\FaceSearchReason;
use App\Modules\FaceRecognition\Enums\FaceSearchStatus;
use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;
use App\Modules\FaceRecognition\Exceptions\SelfieIdempotencyConflictException;
use App\Modules\FaceRecognition\Models\BiometricConsent;
use App\Modules\FaceRecognition\Models\BiometricDeletionRecord;
use App\Modules\FaceRecognition\Models\FaceCollection;
use App\Modules\FaceRecognition\Models\FaceProviderUsageLog;
use App\Modules\FaceRecognition\Models\FaceSearchMatch;
use App\Modules\FaceRecognition\Models\FaceSearchSession;
use App\Modules\FaceRecognition\Models\TemporarySelfie;
use App\Modules\FaceRecognition\Services\MatchDeduplicator;
use App\Modules\MediaAndGalleries\Contracts\AuthorizedAssetSource;
use App\Modules\MediaAndGalleries\Contracts\GalleryAccess;
use App\Modules\MediaAndGalleries\DTOs\AuthorizedGalleryAsset;
use App\Modules\MediaAndGalleries\DTOs\GalleryAccessContext;
use App\Modules\MediaAndGalleries\Enums\GalleryAccessMode;
use App\Modules\MediaAndGalleries\Exceptions\MediaAccessException;
use App\Modules\MediaAndGalleries\Services\PrivateMediaValidator;
use App\Modules\MediaAndGalleries\Support\MediaDatabase as DB;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class EloquentFaceSearchSessionRepository implements FaceSearchSessionRepository, PersonalizedMatchAuthorizer
{
    public function __construct(
        private readonly ConsentLifecycle $consents,
        private readonly FaceCollectionRepository $collections,
        private readonly PrivateMediaValidator $mediaValidator,
        private readonly MatchDeduplicator $deduplicator,
        private readonly AuthorizedAssetSource $assetSource,
        private readonly ?GalleryAccess $galleryAccess = null,
        private readonly ?BiometricExclusionPolicy $exclusionPolicy = null,
        private readonly ?FaceIndexingRepository $indexing = null,
    ) {}

    public function stageTemporarySelfie(
        GalleryAccessContext $context,
        string $disk,
        string $relativePath,
        ?DateTimeImmutable $expiresAt = null,
    ): TemporarySelfie {
        $this->consents->assertActiveConsent($context);

        $maxSelfieBytes = (int) config('face_recognition.search.max_selfie_bytes', 10485760);
        $validated = $this->mediaValidator->validateImageFile($disk, $relativePath, $maxSelfieBytes);
        $fullPath = $this->mediaValidator->resolveContainedPath($disk, $relativePath);
        $checksum = hash_file('sha256', $fullPath);
        if ($checksum === false) {
            throw new BiometricAuthorizationException('Unable to verify temporary selfie digest.');
        }

        $consent = $this->requireActiveConsentRecord($context);

        return TemporarySelfie::query()->create([
            'agency_id' => $context->agencyId,
            'gallery_id' => $context->galleryId,
            'subject_id' => $context->subjectId,
            'grant_id' => $context->authorizationId,
            'consent_id' => $consent->id,
            'disk' => $disk,
            'storage_path' => $relativePath,
            'mime_type' => $validated['mime_type'],
            'byte_size' => $validated['byte_size'],
            'width' => $validated['width'],
            'height' => $validated['height'],
            'content_checksum' => $checksum,
            'status' => 'staged',
            'expires_at' => $expiresAt ?? now()->addMinutes(15),
        ]);
    }

    public function createOrFindSession(
        GalleryAccessContext $context,
        string $collectionId,
        string $idempotencyKey,
        ?string $temporarySelfieId = null,
        ?DateTimeImmutable $expiresAt = null,
    ): FaceSearchSession {
        $this->consents->assertActiveConsent($context);
        $consent = $this->requireActiveConsentRecord($context);

        $collection = FaceCollection::query()
            ->where('agency_id', $context->agencyId)
            ->where('gallery_id', $context->galleryId)
            ->where('id', $collectionId)
            ->where('status', 'active')
            ->first();

        if ($collection === null) {
            throw new BiometricAuthorizationException('Active gallery face collection is unavailable.');
        }

        $existing = $this->findScopedSession($context, $consent->id, $collection->id, (int) $collection->index_generation, $idempotencyKey);
        if ($existing !== null) {
            return $existing;
        }

        if ($temporarySelfieId !== null) {
            $selfie = TemporarySelfie::query()
                ->where('agency_id', $context->agencyId)
                ->where('gallery_id', $context->galleryId)
                ->where('subject_id', $context->subjectId)
                ->where('grant_id', $context->authorizationId)
                ->where('consent_id', $consent->id)
                ->where('id', $temporarySelfieId)
                ->where('status', 'staged')
                ->first();

            if ($selfie === null) {
                throw new BiometricAuthorizationException('Temporary selfie does not belong to active grant/consent or was purged.');
            }
        }

        $ttlSeconds = (int) config('face_recognition.search.result_ttl_seconds', 86400);

        try {
            return DB::transaction(static fn (): FaceSearchSession => FaceSearchSession::query()->create([
                'agency_id' => $context->agencyId,
                'gallery_id' => $context->galleryId,
                'subject_id' => $context->subjectId,
                'grant_id' => $context->authorizationId,
                'consent_id' => $consent->id,
                'collection_id' => $collection->id,
                'temporary_selfie_id' => $temporarySelfieId,
                'provider' => (string) $collection->provider,
                'provider_account_namespace' => (string) $collection->provider_account_namespace,
                'index_generation' => (int) $collection->index_generation,
                'lifecycle_generation' => $context->lifecycleGeneration,
                'idempotency_key' => $idempotencyKey,
                'status' => FaceSearchStatus::Queued->value,
                'execution_phase' => 'idle',
                'execution_claim_generation' => 0,
                'expires_at' => $expiresAt ?? now()->addSeconds($ttlSeconds),
            ]));
        } catch (QueryException) {
            return $this->findScopedSession($context, $consent->id, $collection->id, (int) $collection->index_generation, $idempotencyKey)
                ?? throw new BiometricAuthorizationException('Unable to locate created search session.');
        }
    }

    public function claimForSearchExecution(
        GalleryAccessContext $context,
        string $collectionId,
        string $idempotencyKey,
        string $selfieDigest,
        ?string $temporarySelfieId = null,
        int $leaseSeconds = 45,
        ?DateTimeImmutable $expiresAt = null,
        string $workerId = 'http-request',
    ): SearchExecutionClaim {
        $this->consents->assertActiveConsent($context);
        $consent = $this->requireActiveConsentRecord($context);

        $collection = FaceCollection::query()
            ->where('agency_id', $context->agencyId)
            ->where('gallery_id', $context->galleryId)
            ->where('id', $collectionId)
            ->where('status', 'active')
            ->first();

        if ($collection === null) {
            throw new BiometricAuthorizationException('Active gallery face collection is unavailable.');
        }

        if ($temporarySelfieId !== null) {
            $selfie = TemporarySelfie::query()
                ->where('agency_id', $context->agencyId)
                ->where('gallery_id', $context->galleryId)
                ->where('subject_id', $context->subjectId)
                ->where('grant_id', $context->authorizationId)
                ->where('consent_id', $consent->id)
                ->where('id', $temporarySelfieId)
                ->where('status', 'staged')
                ->first();

            if ($selfie === null || $selfie->expires_at->lessThanOrEqualTo(now())) {
                throw new BiometricAuthorizationException('Temporary selfie does not belong to active grant/consent, expired, or was purged.');
            }
        }

        $ttlSeconds = (int) config('face_recognition.search.result_ttl_seconds', 86400);
        $boundedLease = max(10, $leaseSeconds);

        return DB::transaction(function () use (
            $context,
            $consent,
            $collection,
            $idempotencyKey,
            $selfieDigest,
            $temporarySelfieId,
            $boundedLease,
            $expiresAt,
            $ttlSeconds,
            $workerId,
        ): SearchExecutionClaim {
            $now = now();
            $session = null;

            for ($attempt = 0; $attempt < 2; $attempt++) {
                $session = $this->scopedSessionQuery(
                    $context,
                    $consent->id,
                    $collection->id,
                    (int) $collection->index_generation,
                    $idempotencyKey,
                )->lockForUpdate()->first();

                if ($session !== null) {
                    break;
                }

                $leaseNonce = bin2hex(random_bytes(24));
                try {
                    $created = DB::transaction(static fn (): FaceSearchSession => FaceSearchSession::query()->create([
                        'agency_id' => $context->agencyId,
                        'gallery_id' => $context->galleryId,
                        'subject_id' => $context->subjectId,
                        'grant_id' => $context->authorizationId,
                        'consent_id' => $consent->id,
                        'collection_id' => $collection->id,
                        'temporary_selfie_id' => $temporarySelfieId,
                        'provider' => (string) $collection->provider,
                        'provider_account_namespace' => (string) $collection->provider_account_namespace,
                        'index_generation' => (int) $collection->index_generation,
                        'lifecycle_generation' => $context->lifecycleGeneration,
                        'idempotency_key' => $idempotencyKey,
                        'selfie_digest' => $selfieDigest,
                        'status' => FaceSearchStatus::Queued->value,
                        'execution_phase' => 'claiming',
                        'execution_claim_token' => $leaseNonce,
                        'execution_claim_generation' => 1,
                        'execution_claimed_by' => substr($workerId, 0, 80),
                        'execution_lease_expires_at' => $now->copy()->addSeconds($boundedLease),
                        'expires_at' => $expiresAt ?? $now->copy()->addSeconds($ttlSeconds),
                    ]));

                    return new SearchExecutionClaim(
                        state: SearchExecutionClaim::STATE_CLAIMED,
                        session: $created,
                        claimToken: $leaseNonce,
                        claimGeneration: 1,
                    );
                } catch (QueryException) {
                    // Concurrent racer inserted this scoped key inside savepoint; retry loop to lock that row.
                }
            }

            if ($session === null) {
                throw new BiometricAuthorizationException('Unable to acquire search execution session lock.');
            }

            if ($session->selfie_digest !== null && ! hash_equals((string) $session->selfie_digest, $selfieDigest)) {
                throw new SelfieIdempotencyConflictException('Idempotency key is already bound to a different selfie image.');
            }

            if (
                $session->status === FaceSearchStatus::Cancelled->value
                || $session->cancelled_at !== null
                || $session->execution_phase === 'cancelled'
                || (int) $session->lifecycle_generation !== $context->lifecycleGeneration
            ) {
                throw new BiometricAuthorizationException('Face search session was cancelled or belongs to a retired lifecycle.');
            }

            if (in_array($session->status, [
                FaceSearchStatus::Succeeded->value,
                FaceSearchStatus::NoMatch->value,
                FaceSearchStatus::NoFace->value,
                FaceSearchStatus::LowQualitySelfie->value,
                FaceSearchStatus::MultiFace->value,
            ], true)) {
                if ($session->expires_at !== null && $session->expires_at->lessThanOrEqualTo($now)) {
                    throw new BiometricAuthorizationException('Completed face search session has expired; start a new search.');
                }

                return new SearchExecutionClaim(
                    state: SearchExecutionClaim::STATE_REUSE_COMPLETED,
                    session: $session,
                );
            }

            $providerIdempotencyKey = 'px_srch_'.hash('sha256', implode('|', [
                $context->agencyId,
                $context->galleryId,
                $context->subjectId,
                (string) $collection->id,
                'g'.$collection->index_generation,
                $idempotencyKey,
            ]));

            $existingUsage = FaceProviderUsageLog::query()
                ->where('agency_id', $context->agencyId)
                ->where('provider', (string) $session->provider)
                ->where('operation_type', 'search_selfie')
                ->where('idempotency_key', $providerIdempotencyKey)
                ->lockForUpdate()
                ->first();

            $usageState = $existingUsage?->usage_state;
            if (in_array($session->execution_phase, ['provider_outcome_unknown', 'provider_success_persistence_failed'], true)
                || ($session->status === FaceSearchStatus::Failed->value && $session->reason === FaceSearchReason::AmbiguousOutcome->value)
            ) {
                return new SearchExecutionClaim(
                    state: SearchExecutionClaim::STATE_RECONCILIATION_REQUIRED,
                    session: $session,
                );
            }

            $leaseActive = $session->execution_claim_token !== null
                && $session->execution_lease_expires_at !== null
                && $session->execution_lease_expires_at->greaterThan($now);

            if ($leaseActive && in_array($session->execution_phase, ['claiming', 'reserved_not_transmitted', 'provider_dispatched'], true)) {
                return new SearchExecutionClaim(
                    state: SearchExecutionClaim::STATE_IN_FLIGHT,
                    session: $session,
                );
            }

            if ($session->execution_phase === 'provider_dispatched' || in_array($usageState, ['confirmed', 'ambiguous'], true)) {
                // Lease expired after provider dispatch or charge state became uncertain/confirmed: never auto-re-bill.
                $session->forceFill([
                    'status' => FaceSearchStatus::Failed->value,
                    'reason' => FaceSearchReason::AmbiguousOutcome->value,
                    'execution_phase' => 'provider_outcome_unknown',
                    'execution_claim_token' => null,
                    'execution_lease_expires_at' => null,
                    'usage_status' => $usageState === 'confirmed' ? 'confirmed' : 'ambiguous',
                    'completed_at' => $now,
                ])->save();

                return new SearchExecutionClaim(
                    state: SearchExecutionClaim::STATE_RECONCILIATION_REQUIRED,
                    session: $session->fresh(),
                );
            }

            $nextGeneration = ((int) $session->execution_claim_generation) + 1;
            $leaseNonce = bin2hex(random_bytes(24));

            $session->forceFill([
                'temporary_selfie_id' => $temporarySelfieId ?? $session->temporary_selfie_id,
                'selfie_digest' => $selfieDigest,
                'status' => FaceSearchStatus::Queued->value,
                'reason' => null,
                'execution_phase' => 'claiming',
                'execution_claim_token' => $leaseNonce,
                'execution_claim_generation' => $nextGeneration,
                'execution_claimed_by' => substr($workerId, 0, 80),
                'execution_lease_expires_at' => $now->copy()->addSeconds($boundedLease),
                'completed_at' => null,
            ])->save();

            return new SearchExecutionClaim(
                state: SearchExecutionClaim::STATE_CLAIMED,
                session: $session->fresh(),
                claimToken: $leaseNonce,
                claimGeneration: $nextGeneration,
            );
        });
    }

    public function transitionExecutionPhase(
        GalleryAccessContext $context,
        string $searchSessionId,
        string $claimToken,
        int $claimGeneration,
        string $executionPhase,
        ?string $usageStatus = null,
    ): FaceSearchSession {
        return DB::transaction(function () use (
            $context,
            $searchSessionId,
            $claimToken,
            $claimGeneration,
            $executionPhase,
            $usageStatus,
        ): FaceSearchSession {
            $session = FaceSearchSession::query()
                ->where('agency_id', $context->agencyId)
                ->where('gallery_id', $context->galleryId)
                ->where('subject_id', $context->subjectId)
                ->where('grant_id', $context->authorizationId)
                ->where('id', $searchSessionId)
                ->lockForUpdate()
                ->first();

            if ($session === null) {
                throw new BiometricAuthorizationException('Face search session was not found.');
            }

            if ($session->status === FaceSearchStatus::Cancelled->value || $session->cancelled_at !== null) {
                throw new BiometricAuthorizationException('Face search session has been cancelled.');
            }

            if ($session->execution_claim_token === null
                || ! hash_equals((string) $session->execution_claim_token, $claimToken)
                || (int) $session->execution_claim_generation !== $claimGeneration
            ) {
                throw new BiometricAuthorizationException('Stale search execution worker claim rejected.');
            }

            if ($session->execution_lease_expires_at !== null && $session->execution_lease_expires_at->lessThanOrEqualTo(now())) {
                throw new BiometricAuthorizationException('Search execution claim lease expired prior to phase transition.');
            }

            $updates = ['execution_phase' => $executionPhase];
            if ($usageStatus !== null) {
                $updates['usage_status'] = $usageStatus;
            }
            if ($executionPhase === 'provider_dispatched') {
                $updates['status'] = FaceSearchStatus::Running->value;
            }

            $session->forceFill($updates)->save();

            return $session->fresh();
        });
    }

    public function completeWithDeduplicatedMatches(
        GalleryAccessContext $context,
        string $searchSessionId,
        FaceSearchStatus $status,
        ?FaceSearchReason $reason,
        array $candidates,
        ?string $modelVersion = null,
        ?string $thresholdConfigVersion = null,
        ?float $thresholdUsed = null,
        ?string $usageStatus = null,
        bool $providerTruncated = false,
        array $timingMetrics = [],
        ?string $claimToken = null,
        ?int $claimGeneration = null,
    ): FaceSearchSession {
        $this->consents->assertActiveConsent($context);

        return DB::transaction(function () use (
            $context,
            $searchSessionId,
            $status,
            $reason,
            $candidates,
            $modelVersion,
            $thresholdConfigVersion,
            $thresholdUsed,
            $usageStatus,
            $providerTruncated,
            $timingMetrics,
            $claimToken,
            $claimGeneration,
        ): FaceSearchSession {
            $session = FaceSearchSession::query()
                ->where('agency_id', $context->agencyId)
                ->where('gallery_id', $context->galleryId)
                ->where('subject_id', $context->subjectId)
                ->where('grant_id', $context->authorizationId)
                ->where('id', $searchSessionId)
                ->lockForUpdate()
                ->first();

            if ($session === null) {
                throw new BiometricAuthorizationException('Face search session was not found for authorized subject.');
            }

            if ($session->status === FaceSearchStatus::Cancelled->value || $session->cancelled_at !== null) {
                throw new BiometricAuthorizationException('Face search session was cancelled prior to result persistence.');
            }

            if ((int) $session->lifecycle_generation !== $context->lifecycleGeneration) {
                throw new BiometricAuthorizationException('Face search session lifecycle generation has retired.');
            }

            if ($claimToken !== null || $session->execution_claim_token !== null) {
                if ($claimToken === null
                    || $claimGeneration === null
                    || $session->execution_claim_token === null
                    || ! hash_equals((string) $session->execution_claim_token, $claimToken)
                    || (int) $session->execution_claim_generation !== $claimGeneration
                ) {
                    throw new BiometricAuthorizationException('Stale search worker attempted to overwrite fenced execution claim.');
                }
            }

            $collection = FaceCollection::query()
                ->where('agency_id', $context->agencyId)
                ->where('gallery_id', $context->galleryId)
                ->where('id', $session->collection_id)
                ->where('status', 'active')
                ->first();

            if ($collection === null || (int) $collection->index_generation !== (int) $session->index_generation) {
                throw new BiometricAuthorizationException('Face search session belongs to a stale index generation.');
            }

            $sessionContext = new FaceSearchSessionContext(
                searchSessionId: (string) $session->id,
                agencyId: (string) $session->agency_id,
                galleryId: (string) $session->gallery_id,
                subjectId: (string) $session->subject_id,
                authorizationId: (string) $session->grant_id,
                provider: (string) $session->provider,
                providerAccountNamespace: (string) $session->provider_account_namespace,
                collectionId: (string) $session->collection_id,
                indexGeneration: (int) $session->index_generation,
                lifecycleGeneration: (int) $session->lifecycle_generation,
            );

            $candidatePhotoIds = array_values(array_unique(array_map(
                static fn (FaceMatchCandidate $candidate): string => $candidate->providerPhotoId,
                $candidates,
            )));

            /** @var array<string, IndexedAssetMapping> $mappings */
            $mappings = $this->collections->resolveIndexedAssetMappingsBatch($collection, $candidatePhotoIds);

            $ranked = $this->deduplicator->deduplicateAndRank(
                context: $context,
                session: $sessionContext,
                candidates: $candidates,
                indexedMappings: $mappings,
            );

            $rank = 1;
            $deduplicatedCount = 0;
            $matchRows = [];
            $now = now();
            foreach ($ranked as $entry) {
                /** @var AuthorizedGalleryAsset $asset */
                $asset = $entry['asset'];
                $score = $entry['similarityScore'];

                $matchRows[] = [
                    'id' => (string) Str::uuid(),
                    'agency_id' => $context->agencyId,
                    'gallery_id' => $context->galleryId,
                    'search_session_id' => $session->id,
                    'gallery_asset_id' => $asset->assetId,
                    'matched_asset_version' => $asset->assetVersion,
                    'similarity_score' => $score,
                    'rank_order' => $rank++,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $deduplicatedCount++;
            }

            if ($matchRows !== []) {
                foreach (array_chunk($matchRows, 250) as $matchChunk) {
                    FaceSearchMatch::query()->upsert(
                        $matchChunk,
                        ['agency_id', 'search_session_id', 'gallery_asset_id'],
                        ['gallery_id', 'matched_asset_version', 'similarity_score', 'rank_order', 'updated_at'],
                    );
                }
            }

            $resolvedStatus = $status;
            $resolvedReason = $reason;
            if ($status === FaceSearchStatus::Succeeded && $deduplicatedCount === 0 && ($reason === null || $reason === FaceSearchReason::Matched)) {
                $resolvedStatus = FaceSearchStatus::NoMatch;
                $resolvedReason = FaceSearchReason::NoMatch;
            }

            $session->forceFill([
                'status' => $resolvedStatus->value,
                'reason' => $resolvedReason?->value,
                'execution_phase' => 'completed',
                'execution_claim_token' => null,
                'execution_lease_expires_at' => null,
                'match_count' => $deduplicatedCount,
                'model_version' => $modelVersion !== null ? substr($modelVersion, 0, 64) : $session->model_version,
                'threshold_config_version' => $thresholdConfigVersion !== null ? substr($thresholdConfigVersion, 0, 48) : $session->threshold_config_version,
                'threshold_used' => $thresholdUsed ?? $session->threshold_used,
                'usage_status' => $usageStatus ?? $session->usage_status,
                'provider_truncated' => $providerTruncated,
                'timing_metrics' => $timingMetrics !== [] ? $timingMetrics : $session->timing_metrics,
                'completed_at' => now(),
            ])->save();

            if ($session->temporary_selfie_id !== null) {
                TemporarySelfie::query()
                    ->where('agency_id', $context->agencyId)
                    ->where('id', $session->temporary_selfie_id)
                    ->where('status', 'staged')
                    ->update([
                        'status' => 'consumed',
                        'updated_at' => now(),
                    ]);
            }

            return $session->fresh();
        });
    }

    public function updateSessionFailureState(
        GalleryAccessContext $context,
        string $searchSessionId,
        FaceSearchStatus $status,
        ?FaceSearchReason $reason = null,
        ?string $usageStatus = null,
        array $timingMetrics = [],
        ?string $claimToken = null,
        ?int $claimGeneration = null,
        ?string $executionPhase = null,
    ): FaceSearchSession {
        return DB::transaction(function () use (
            $context,
            $searchSessionId,
            $status,
            $reason,
            $usageStatus,
            $timingMetrics,
            $claimToken,
            $claimGeneration,
            $executionPhase,
        ): FaceSearchSession {
            $session = FaceSearchSession::query()
                ->where('agency_id', $context->agencyId)
                ->where('gallery_id', $context->galleryId)
                ->where('subject_id', $context->subjectId)
                ->where('grant_id', $context->authorizationId)
                ->where('id', $searchSessionId)
                ->lockForUpdate()
                ->first();

            if ($session === null) {
                throw new BiometricAuthorizationException('Face search session was not found.');
            }

            if ($status !== FaceSearchStatus::Cancelled) {
                if (
                    $session->status === FaceSearchStatus::Cancelled->value
                    || $session->cancelled_at !== null
                    || $session->status === FaceSearchStatus::Succeeded->value
                ) {
                    throw new BiometricAuthorizationException('Cannot overwrite terminal or cancelled face search session state.');
                }

                if ($claimToken !== null || $session->execution_claim_token !== null) {
                    if ($claimToken === null
                        || $claimGeneration === null
                        || $session->execution_claim_token === null
                        || ! hash_equals((string) $session->execution_claim_token, $claimToken)
                        || (int) $session->execution_claim_generation !== $claimGeneration
                    ) {
                        throw new BiometricAuthorizationException('Stale search worker cannot overwrite fenced failure state.');
                    }
                }
            }

            $resolvedPhase = $executionPhase;
            if ($resolvedPhase === null) {
                $resolvedPhase = match (true) {
                    $status === FaceSearchStatus::Cancelled => 'cancelled',
                    $reason === FaceSearchReason::AmbiguousOutcome => 'provider_outcome_unknown',
                    default => 'confirmed_uncharged_failure',
                };
            }

            $updates = [
                'status' => $status->value,
                'reason' => $reason?->value,
                'execution_phase' => $resolvedPhase,
                'execution_claim_token' => null,
                'execution_lease_expires_at' => null,
                'usage_status' => $usageStatus ?? $session->usage_status,
                'timing_metrics' => $timingMetrics !== [] ? $timingMetrics : $session->timing_metrics,
                'completed_at' => now(),
            ];
            if ($status === FaceSearchStatus::Cancelled) {
                $updates['cancelled_at'] = now();
            }

            $session->forceFill($updates)->save();

            return $session->fresh();
        });
    }

    public function findLatestAuthorizedSession(GalleryAccessContext $context): ?FaceSearchSession
    {
        $now = now();

        $session = FaceSearchSession::query()
            ->where('agency_id', $context->agencyId)
            ->where('gallery_id', $context->galleryId)
            ->where('subject_id', $context->subjectId)
            ->where('grant_id', $context->authorizationId)
            ->where('lifecycle_generation', $context->lifecycleGeneration)
            ->whereNull('cancelled_at')
            ->whereIn('status', [
                FaceSearchStatus::Succeeded->value,
                FaceSearchStatus::NoMatch->value,
                FaceSearchStatus::NoFace->value,
                FaceSearchStatus::LowQualitySelfie->value,
                FaceSearchStatus::MultiFace->value,
            ])
            ->where(function ($q) use ($now): void {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', $now);
            })
            ->latest('completed_at')
            ->first();

        if ($session === null) {
            return null;
        }

        $activeCollection = FaceCollection::query()
            ->where('agency_id', $context->agencyId)
            ->where('gallery_id', $context->galleryId)
            ->where('id', $session->collection_id)
            ->where('status', 'active')
            ->first();

        if ($activeCollection === null || (int) $activeCollection->index_generation !== (int) $session->index_generation) {
            return null;
        }

        return $session;
    }

    public function assertAssetAuthorizedForSubject(
        GalleryAccessContext $context,
        string $searchSessionId,
        string $assetId,
        int $expectedVersion,
    ): void {
        if ($context->accessMode !== GalleryAccessMode::Personalized) {
            throw new BiometricAuthorizationException('Personalized gallery mode is required for biometric asset delivery.');
        }

        try {
            $this->galleryAccess?->assertSubjectEligible($context);
        } catch (MediaAccessException $e) {
            throw new BiometricAuthorizationException($e->getMessage(), 0, $e);
        }

        $this->consents->assertActiveConsent($context);
        $consent = $this->requireActiveConsentRecord($context);

        $session = FaceSearchSession::query()
            ->where('agency_id', $context->agencyId)
            ->where('gallery_id', $context->galleryId)
            ->where('subject_id', $context->subjectId)
            ->where('grant_id', $context->authorizationId)
            ->where('consent_id', $consent->id)
            ->where('id', $searchSessionId)
            ->first();

        if (
            $session === null
            || $session->status !== FaceSearchStatus::Succeeded->value
            || $session->cancelled_at !== null
            || (int) $session->lifecycle_generation !== $context->lifecycleGeneration
            || ($session->expires_at !== null && $session->expires_at->lessThanOrEqualTo(now()))
        ) {
            throw new BiometricAuthorizationException('No active personalized search session authorizes access to this asset.');
        }

        $activeCollection = FaceCollection::query()
            ->where('agency_id', $context->agencyId)
            ->where('gallery_id', $context->galleryId)
            ->where('id', $session->collection_id)
            ->where('status', 'active')
            ->first();

        if ($activeCollection === null || (int) $activeCollection->index_generation !== (int) $session->index_generation) {
            throw new BiometricAuthorizationException('Personalized search session belongs to an inactive or stale collection generation.');
        }

        $this->assertCollectionNotErasedForSubject($context, $session->collection_id);

        $matched = FaceSearchMatch::query()
            ->where('agency_id', $context->agencyId)
            ->where('gallery_id', $context->galleryId)
            ->where('search_session_id', $session->id)
            ->where('gallery_asset_id', $assetId)
            ->where('matched_asset_version', $expectedVersion)
            ->exists();

        if (! $matched) {
            throw new BiometricAuthorizationException('Asset is not part of the specified personalized search session match set.');
        }

        if ($this->exclusionPolicy?->isAssetExcludedFromIndexing(
            $context->agencyId,
            $context->galleryId,
            $assetId,
            $expectedVersion,
            (string) $activeCollection->id,
        ) === true) {
            throw new BiometricAuthorizationException('Asset has been excluded from biometric delivery.');
        }
    }

    public function paginateAuthorizedMatches(
        GalleryAccessContext $context,
        string $searchSessionId,
        int $page = 1,
        int $perPage = 20,
    ): DeduplicatedSearchPage {
        if ($page < 1 || $perPage < 1 || $perPage > 50) {
            throw new InvalidArgumentException('Invalid search result pagination bounds.');
        }

        if ($context->accessMode !== GalleryAccessMode::Personalized) {
            throw new BiometricAuthorizationException('Personalized gallery mode is required for face match pagination.');
        }

        try {
            $this->galleryAccess?->assertSubjectEligible($context);
        } catch (MediaAccessException $e) {
            throw new BiometricAuthorizationException($e->getMessage(), 0, $e);
        }

        $this->consents->assertActiveConsent($context);
        $consent = $this->requireActiveConsentRecord($context);

        $session = FaceSearchSession::query()
            ->where('agency_id', $context->agencyId)
            ->where('gallery_id', $context->galleryId)
            ->where('subject_id', $context->subjectId)
            ->where('grant_id', $context->authorizationId)
            ->where('consent_id', $consent->id)
            ->where('id', $searchSessionId)
            ->first();

        if ($session === null) {
            throw new BiometricAuthorizationException('Face search session does not belong to authorized subject.');
        }

        if ($session->status === FaceSearchStatus::Cancelled->value || $session->cancelled_at !== null) {
            throw new BiometricAuthorizationException('Face search session has been cancelled.');
        }

        if ((int) $session->lifecycle_generation !== $context->lifecycleGeneration) {
            throw new BiometricAuthorizationException('Face search session belongs to a retired lifecycle generation.');
        }

        if ($session->expires_at !== null && $session->expires_at->lessThanOrEqualTo(now())) {
            throw new BiometricAuthorizationException('Face search session has expired.');
        }

        $activeCollection = FaceCollection::query()
            ->where('agency_id', $context->agencyId)
            ->where('gallery_id', $context->galleryId)
            ->where('id', $session->collection_id)
            ->where('status', 'active')
            ->first();

        if ($activeCollection === null || (int) $activeCollection->index_generation !== (int) $session->index_generation) {
            throw new BiometricAuthorizationException('Face search session belongs to a stale index generation.');
        }

        $this->assertCollectionNotErasedForSubject($context, $session->collection_id);

        // Database-backed authorization query filtering inactive storage, excluded versions, and unpublished assets BEFORE pagination.
        $baseQuery = FaceSearchMatch::query()
            ->select([
                'face_search_matches.gallery_asset_id',
                'face_search_matches.matched_asset_version',
                'face_search_matches.similarity_score',
                'face_search_matches.rank_order',
                'gallery_assets.storage_object_id',
            ])
            ->join('gallery_assets', function ($join) use ($context): void {
                $join->on('gallery_assets.id', '=', 'face_search_matches.gallery_asset_id')
                    ->on('gallery_assets.agency_id', '=', 'face_search_matches.agency_id')
                    ->on('gallery_assets.gallery_id', '=', 'face_search_matches.gallery_id')
                    ->on('gallery_assets.current_version', '=', 'face_search_matches.matched_asset_version')
                    ->where('gallery_assets.agency_id', '=', $context->agencyId)
                    ->where('gallery_assets.gallery_id', '=', $context->galleryId)
                    ->where('gallery_assets.publication_status', '=', 'published')
                    ->where('gallery_assets.biometric_excluded', '=', false);
            })
            ->join('storage_objects', function ($join) use ($context): void {
                $join->on('storage_objects.id', '=', 'gallery_assets.storage_object_id')
                    ->on('storage_objects.agency_id', '=', 'gallery_assets.agency_id')
                    ->where('storage_objects.agency_id', '=', $context->agencyId)
                    ->where('storage_objects.status', '=', 'active');
            })
            ->leftJoin('agency_storage_connections', function ($join) use ($context): void {
                $join->on('agency_storage_connections.id', '=', 'storage_objects.storage_connection_id')
                    ->on('agency_storage_connections.agency_id', '=', 'storage_objects.agency_id')
                    ->where('agency_storage_connections.agency_id', '=', $context->agencyId);
            })
            ->where(function ($query): void {
                $query->whereNull('storage_objects.storage_connection_id')
                    ->orWhere('agency_storage_connections.status', '=', 'active');
            })
            ->whereNotExists(function ($sub) use ($context, $activeCollection): void {
                $sub->select(DB::raw('1'))
                    ->from('face_asset_index_states')
                    ->whereColumn('face_asset_index_states.gallery_asset_id', 'face_search_matches.gallery_asset_id')
                    ->whereColumn('face_asset_index_states.asset_version', 'face_search_matches.matched_asset_version')
                    ->where('face_asset_index_states.agency_id', '=', $context->agencyId)
                    ->where('face_asset_index_states.gallery_id', '=', $context->galleryId)
                    ->where('face_asset_index_states.collection_id', '=', $activeCollection->id)
                    ->whereIn('face_asset_index_states.status', ['excluded', 'deleted']);
            })
            ->where('face_search_matches.agency_id', $context->agencyId)
            ->where('face_search_matches.gallery_id', $context->galleryId)
            ->where('face_search_matches.search_session_id', $session->id);

        $total = (int) (clone $baseQuery)->count();
        $offset = ($page - 1) * $perPage;

        $rows = (clone $baseQuery)
            ->orderByDesc('face_search_matches.similarity_score')
            ->orderBy('face_search_matches.rank_order')
            ->orderBy('face_search_matches.gallery_asset_id')
            ->offset($offset)
            ->limit($perPage)
            ->get();

        $assetIds = [];
        foreach ($rows as $row) {
            $assetIds[] = (string) $row->gallery_asset_id;
        }

        $authorizedMap = [];
        foreach ($this->assetSource->filterAuthorizedPublishedAssets($context, $assetIds) as $authorizedAsset) {
            $authorizedMap[$authorizedAsset->assetId] = $authorizedAsset;
        }

        $items = [];
        foreach ($rows as $row) {
            $assetId = (string) $row->gallery_asset_id;
            if (! isset($authorizedMap[$assetId])) {
                continue;
            }
            $asset = $authorizedMap[$assetId];
            if ($asset->assetVersion !== (int) $row->matched_asset_version) {
                continue;
            }

            $items[] = [
                'asset' => $asset,
                'similarityScore' => (float) $row->similarity_score,
            ];
        }

        $indexingInProgress = false;
        if ($this->indexing !== null) {
            $stateCounts = $this->indexing->galleryStateCounts($context->agencyId, $context->galleryId, (int) $activeCollection->index_generation);
            $indexingInProgress = ($stateCounts['pending'] > 0 || $stateCounts['processing'] > 0);
        }

        return new DeduplicatedSearchPage(
            items: $items,
            page: $page,
            perPage: $perPage,
            total: $total,
            hasMore: ($offset + count($items)) < $total,
            searchSessionId: (string) $session->id,
            status: (string) $session->status,
            reason: $session->reason,
            modelVersion: $session->model_version,
            thresholdConfigVersion: $session->threshold_config_version,
            providerTruncated: (bool) $session->provider_truncated,
            indexingInProgress: $indexingInProgress,
            timingMetrics: is_array($session->timing_metrics) ? $session->timing_metrics : [],
        );
    }

    private function findScopedSession(
        GalleryAccessContext $context,
        string $consentId,
        string $collectionId,
        int $indexGeneration,
        string $idempotencyKey,
    ): ?FaceSearchSession {
        return $this->scopedSessionQuery($context, $consentId, $collectionId, $indexGeneration, $idempotencyKey)->first();
    }

    /**
     * @return Builder<FaceSearchSession>
     */
    private function scopedSessionQuery(
        GalleryAccessContext $context,
        string $consentId,
        string $collectionId,
        int $indexGeneration,
        string $idempotencyKey,
    ): Builder {
        return FaceSearchSession::query()
            ->where('agency_id', $context->agencyId)
            ->where('gallery_id', $context->galleryId)
            ->where('subject_id', $context->subjectId)
            ->where('grant_id', $context->authorizationId)
            ->where('consent_id', $consentId)
            ->where('collection_id', $collectionId)
            ->where('index_generation', $indexGeneration)
            ->where('idempotency_key', $idempotencyKey);
    }

    private function assertCollectionNotErasedForSubject(GalleryAccessContext $context, string $collectionId): void
    {
        $erased = BiometricDeletionRecord::query()
            ->where('agency_id', $context->agencyId)
            ->where('gallery_id', $context->galleryId)
            ->where(function ($query) use ($context, $collectionId): void {
                $query->where(function ($q) use ($collectionId): void {
                    $q->whereIn('scope', ['gallery', 'collection'])
                        ->where('collection_id', $collectionId);
                })->orWhere(function ($q) use ($context): void {
                    $q->where('scope', 'subject')
                        ->where('subject_id', $context->subjectId)
                        ->where('grant_id', $context->authorizationId);
                });
            })
            ->where('phase', '!=', 'failed')
            ->exists();

        if ($erased) {
            throw new BiometricAuthorizationException('Biometric data for this collection or subject has been erased.');
        }
    }

    private function requireActiveConsentRecord(GalleryAccessContext $context): BiometricConsent
    {
        $now = now();
        $consent = BiometricConsent::query()
            ->where('agency_id', $context->agencyId)
            ->where('gallery_id', $context->galleryId)
            ->where('subject_id', $context->subjectId)
            ->where('grant_id', $context->authorizationId)
            ->where('lifecycle_generation', $context->lifecycleGeneration)
            ->where('status', 'granted')
            ->whereNull('withdrawn_at')
            ->where(function ($query) use ($now): void {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', $now);
            })
            ->first();

        if ($consent === null) {
            throw new BiometricAuthorizationException('Active biometric consent record was not found.');
        }

        return $consent;
    }
}
