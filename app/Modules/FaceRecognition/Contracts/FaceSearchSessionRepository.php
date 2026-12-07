<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Contracts;

use App\Modules\FaceRecognition\DTOs\DeduplicatedSearchPage;
use App\Modules\FaceRecognition\DTOs\FaceMatchCandidate;
use App\Modules\FaceRecognition\DTOs\SearchExecutionClaim;
use App\Modules\FaceRecognition\Enums\FaceSearchReason;
use App\Modules\FaceRecognition\Enums\FaceSearchStatus;
use App\Modules\FaceRecognition\Models\FaceSearchSession;
use App\Modules\FaceRecognition\Models\TemporarySelfie;
use App\Modules\MediaAndGalleries\DTOs\GalleryAccessContext;
use DateTimeImmutable;

interface FaceSearchSessionRepository
{
    public function stageTemporarySelfie(
        GalleryAccessContext $context,
        string $disk,
        string $relativePath,
        ?DateTimeImmutable $expiresAt = null,
    ): TemporarySelfie;

    public function createOrFindSession(
        GalleryAccessContext $context,
        string $collectionId,
        string $idempotencyKey,
        ?string $temporarySelfieId = null,
        ?DateTimeImmutable $expiresAt = null,
    ): FaceSearchSession;

    public function claimForSearchExecution(
        GalleryAccessContext $context,
        string $collectionId,
        string $idempotencyKey,
        string $selfieDigest,
        ?string $temporarySelfieId = null,
        int $leaseSeconds = 45,
        ?DateTimeImmutable $expiresAt = null,
        string $workerId = 'http-request',
    ): SearchExecutionClaim;

    public function transitionExecutionPhase(
        GalleryAccessContext $context,
        string $searchSessionId,
        string $claimToken,
        int $claimGeneration,
        string $executionPhase,
        ?string $usageStatus = null,
    ): FaceSearchSession;

    /**
     * @param  list<FaceMatchCandidate>  $candidates
     * @param  array<string, int|float>  $timingMetrics
     */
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
    ): FaceSearchSession;

    /**
     * @param  array<string, int|float>  $timingMetrics
     */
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
    ): FaceSearchSession;

    public function findLatestAuthorizedSession(GalleryAccessContext $context): ?FaceSearchSession;

    public function paginateAuthorizedMatches(
        GalleryAccessContext $context,
        string $searchSessionId,
        int $page = 1,
        int $perPage = 20,
    ): DeduplicatedSearchPage;
}
