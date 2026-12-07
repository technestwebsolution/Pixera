<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Contracts;

use App\Modules\FaceRecognition\DTOs\DeduplicatedSearchPage;
use App\Modules\FaceRecognition\DTOs\PrivateSelfieInput;
use App\Modules\MediaAndGalleries\DTOs\GalleryAccessContext;

interface GalleryFaceSearch
{
    public function submitSelfieSearch(GalleryAccessContext $context, PrivateSelfieInput $selfie, string $idempotencyKey): string;

    public function paginateAuthorizedMatches(GalleryAccessContext $context, string $searchId, int $page = 1, int $perPage = 20): DeduplicatedSearchPage;
}
