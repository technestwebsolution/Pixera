<?php

declare(strict_types=1);

namespace Tests\Fakes\FaceRecognition;

use App\Modules\FaceRecognition\Contracts\ConsentLifecycle;
use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;
use App\Modules\MediaAndGalleries\DTOs\GalleryAccessContext;

final class InMemoryConsentLifecycle implements ConsentLifecycle
{
    /** @var array<string, bool> */
    private array $consents = [];

    public function grantConsent(GalleryAccessContext $context): void
    {
        $this->consents[$this->key($context)] = true;
    }

    public function withdrawConsent(GalleryAccessContext $context): void
    {
        $this->consents[$this->key($context)] = false;
    }

    public function hasActiveConsent(GalleryAccessContext $context): bool
    {
        return $this->consents[$this->key($context)] ?? false;
    }

    public function assertActiveConsent(GalleryAccessContext $context): void
    {
        if (! $this->hasActiveConsent($context)) {
            throw new BiometricAuthorizationException('Active biometric consent is required.');
        }
    }

    private function key(GalleryAccessContext $context): string
    {
        return implode('|', [
            $context->agencyId,
            $context->galleryId,
            $context->subjectId,
            $context->authorizationKind->value,
            $context->authorizationId,
        ]);
    }
}
