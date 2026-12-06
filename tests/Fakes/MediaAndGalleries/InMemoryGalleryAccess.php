<?php

declare(strict_types=1);

namespace Tests\Fakes\MediaAndGalleries;

use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;
use App\Modules\MediaAndGalleries\Contracts\GalleryAccess;
use App\Modules\MediaAndGalleries\DTOs\GalleryAccessContext;
use App\Modules\MediaAndGalleries\DTOs\GalleryAccessRequest;
use App\Modules\MediaAndGalleries\Enums\GalleryAccessMode;
use App\Modules\MediaAndGalleries\Enums\GalleryAuthorizationKind;

final class InMemoryGalleryAccess implements GalleryAccess
{
    /** @var array<string, bool> */
    private array $eligibleGrants = [];

    /** @var array<string, int> */
    private array $galleryGenerations = [];

    public function allowGrant(
        string $agencyId,
        string $galleryId,
        string $subjectId,
        string $authorizationId,
        int $lifecycleGeneration = 1,
    ): void {
        $this->eligibleGrants[$this->key($agencyId, $galleryId, $subjectId, $authorizationId)] = true;
        $this->galleryGenerations[$agencyId.'|'.$galleryId] = $lifecycleGeneration;
    }

    public function revokeGrant(string $agencyId, string $galleryId, string $subjectId, string $authorizationId): void
    {
        $this->eligibleGrants[$this->key($agencyId, $galleryId, $subjectId, $authorizationId)] = false;
    }

    public function bumpGalleryGeneration(string $agencyId, string $galleryId): int
    {
        $key = $agencyId.'|'.$galleryId;
        $this->galleryGenerations[$key] = ($this->galleryGenerations[$key] ?? 1) + 1;

        return $this->galleryGenerations[$key];
    }

    public function authorize(GalleryAccessRequest $request): GalleryAccessContext
    {
        $key = $this->key($request->agencyId, $request->galleryId, $request->subjectId, $request->authorizationId);
        if (($this->eligibleGrants[$key] ?? false) !== true) {
            throw new BiometricAuthorizationException('Gallery grant is missing or revoked.');
        }

        return new GalleryAccessContext(
            agencyId: $request->agencyId,
            galleryId: $request->galleryId,
            subjectId: $request->subjectId,
            authorizationKind: $request->authorizationKind,
            authorizationId: $request->authorizationId,
            accessMode: $request->requestedMode,
            lifecycleGeneration: $this->galleryGenerations[$request->agencyId.'|'.$request->galleryId] ?? 1,
            downloadAllowed: false,
            watermarkRequired: true,
            principalId: $request->principalId,
        );
    }

    public function authorizeByCapabilityToken(
        string $agencyId,
        string $galleryId,
        string $rawCapability,
        GalleryAccessMode $requestedMode,
    ): GalleryAccessContext {
        if (trim($rawCapability) === '') {
            throw new BiometricAuthorizationException('Gallery grant is missing or revoked.');
        }

        return $this->authorize(new GalleryAccessRequest(
            agencyId: $agencyId,
            galleryId: $galleryId,
            subjectId: 'guest-'.$rawCapability,
            authorizationKind: GalleryAuthorizationKind::Guest,
            authorizationId: 'grant-'.$rawCapability,
            requestedMode: $requestedMode,
        ));
    }

    public function authorizedGalleryMetadata(string $agencyId, string $galleryId): ?array
    {
        return [
            'title' => 'Synthetic Gallery',
            'full_gallery_enabled' => true,
            'face_recognition_enabled' => true,
            'biometric_indexing_authorized' => true,
            'expires_at' => null,
        ];
    }

    public function assertSubjectEligible(GalleryAccessContext $context): void
    {
        $key = $this->key($context->agencyId, $context->galleryId, $context->subjectId, $context->authorizationId);
        if (($this->eligibleGrants[$key] ?? false) !== true) {
            throw new BiometricAuthorizationException('Gallery grant is no longer eligible.');
        }
        $currentGeneration = $this->galleryGenerations[$context->agencyId.'|'.$context->galleryId] ?? 1;
        if ($context->lifecycleGeneration !== $currentGeneration) {
            throw new BiometricAuthorizationException('Gallery lifecycle generation is stale.');
        }
    }

    private function key(string $agencyId, string $galleryId, string $subjectId, string $authorizationId): string
    {
        return $agencyId.'|'.$galleryId.'|'.$subjectId.'|'.$authorizationId;
    }
}
