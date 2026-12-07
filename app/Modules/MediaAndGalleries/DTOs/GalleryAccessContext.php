<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\DTOs;

use App\Modules\MediaAndGalleries\Enums\GalleryAccessMode;
use App\Modules\MediaAndGalleries\Enums\GalleryAuthorizationKind;
use DateTimeImmutable;
use InvalidArgumentException;

/** Verified gallery grant context issued by M06; never constructed directly from untrusted caller input. */
final readonly class GalleryAccessContext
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
        public GalleryAccessMode $accessMode,
        public int $lifecycleGeneration,
        public bool $downloadAllowed,
        public bool $watermarkRequired,
        public ?DateTimeImmutable $expiresAt = null,
        public ?int $principalId = null,
    ) {
        foreach ([$agencyId, $galleryId, $subjectId, $authorizationId] as $reference) {
            if (preg_match('/\A(?![\s\p{Z}]*\z)[^\p{Cc}]+\z/u', $reference) !== 1) {
                throw new InvalidArgumentException('Invalid gallery access context reference.');
            }
        }
        if ($lifecycleGeneration <= 0) {
            throw new InvalidArgumentException('Lifecycle generation must be positive.');
        }

        $this->agencyId = $agencyId;
        $this->galleryId = $galleryId;
        $this->subjectId = $subjectId;
        $this->authorizationId = $authorizationId;
    }
}
