<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\DTOs;

use InvalidArgumentException;

/** Opaque tenant/gallery/generation scoped collection identifier; never embeds PII. */
final readonly class ProviderCollectionKey
{
    public string $externalCollectionId;

    public function __construct(
        public string $agencyId,
        public string $galleryId,
        public int $indexGeneration = 1,
        ?string $rawOverrideId = null,
    ) {
        if ($rawOverrideId !== null) {
            if (preg_match('/\A[A-Za-z0-9._-]{1,128}\z/', $rawOverrideId) !== 1) {
                throw new InvalidArgumentException('Invalid raw sandbox collection identifier.');
            }
            $this->externalCollectionId = $rawOverrideId;

            return;
        }

        if (trim($agencyId) === '' || trim($galleryId) === '' || $indexGeneration <= 0) {
            throw new InvalidArgumentException('Collection key requires valid agency, gallery and generation.');
        }

        $digest = substr(hash('sha256', $agencyId.'|'.$galleryId.'|'.$indexGeneration), 0, 24);
        $this->externalCollectionId = 'px_col_'.$digest.'_g'.$indexGeneration;
    }

    public static function forSandboxProbe(string $collectionId): self
    {
        return new self('sandbox', 'sandbox', 1, $collectionId);
    }
}
