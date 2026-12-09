<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\DTOs;

use App\Modules\MediaAndGalleries\Enums\GalleryAccessMode;
use App\Modules\MediaAndGalleries\Enums\GalleryAuthorizationKind;
use InvalidArgumentException;

final readonly class GalleryAccessRequest
{
    public string $agencyId;

    public string $galleryId;

    public string $subjectId;

    public string $authorizationId;

    public function __construct(
        string $agencyId,
        string $galleryId,
        string $subjectId,
        public GalleryAuthorizationKind $authorizationKind,
        string $authorizationId,
        public GalleryAccessMode $requestedMode,
        public ?int $principalId = null,
    ) {
        foreach ([$agencyId, $galleryId, $subjectId, $authorizationId] as $reference) {
            if (preg_match('/\A(?![\s\p{Z}]*\z)[^\p{Cc}]+\z/u', $reference) !== 1) {
                throw new InvalidArgumentException('Invalid gallery access request reference.');
            }
        }
        if ($principalId !== null && $principalId <= 0) {
            throw new InvalidArgumentException('Principal ID must be positive when supplied.');
        }
        if ($authorizationKind === GalleryAuthorizationKind::Account && $principalId === null) {
            throw new InvalidArgumentException('Account gallery authorization requires a principal ID.');
        }

        $this->agencyId = $agencyId;
        $this->galleryId = $galleryId;
        $this->subjectId = $subjectId;
        $this->authorizationId = $authorizationId;
    }
}
