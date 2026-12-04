<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Contracts;

use App\Modules\FaceRecognition\DTOs\DeduplicatedSearchPage;
use App\Modules\FaceRecognition\DTOs\FaceMatchCandidate;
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

    /**
     * @param  list<FaceMatchCandidate>  $candidates
     */
    public function completeWithDeduplicatedMatches(
        GalleryAccessContext $context,
        string $searchSessionId,
        FaceSearchStatus $status,
        ?FaceSearchReason $reason,
        array $candidates,
    ): FaceSearchSession;

    public function paginateAuthorizedMatches(
        GalleryAccessContext $context,
        string $searchSessionId,
        int $page = 1,
        int $perPage = 20,
    ): DeduplicatedSearchPage;
}
