<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Contracts;

use App\Modules\MediaAndGalleries\DTOs\GalleryAccessContext;
use App\Modules\MediaAndGalleries\DTOs\GalleryAccessRequest;
use App\Modules\MediaAndGalleries\Enums\GalleryAccessMode;

interface GalleryAccess
{
    public function authorize(GalleryAccessRequest $request): GalleryAccessContext;

    public function authorizeByCapabilityToken(
        string $agencyId,
        string $galleryId,
        string $rawCapability,
        GalleryAccessMode $requestedMode,
    ): GalleryAccessContext;

    public function assertSubjectEligible(GalleryAccessContext $context): void;

    /**
     * @return array{
     *     title: string,
     *     full_gallery_enabled: bool,
     *     face_recognition_enabled: bool,
     *     biometric_indexing_authorized: bool,
     *     expires_at: ?string,
     *     theme: array{font: string, color_mode: string, photo_size: string, padding: string, template: string}
     * }|null
     */
    public function authorizedGalleryMetadata(string $agencyId, string $galleryId): ?array;
}
