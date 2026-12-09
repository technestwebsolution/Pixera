<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Contracts;

use App\Modules\MediaAndGalleries\DTOs\GalleryAccessContext;

/**
 * Authorizes whether a Personalized guest session may receive a specific asset version,
 * revalidating consent, session expiry, collection generation, and non-exclusion.
 */
interface PersonalizedMatchAuthorizer
{
    public function assertAssetAuthorizedForSubject(
        GalleryAccessContext $context,
        string $searchSessionId,
        string $assetId,
        int $expectedVersion,
    ): void;
}
