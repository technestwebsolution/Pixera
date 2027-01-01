<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Repositories;

use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\MediaAndGalleries\Contracts\GalleryAccess;
use App\Modules\MediaAndGalleries\DTOs\GalleryAccessContext;
use App\Modules\MediaAndGalleries\DTOs\GalleryAccessRequest;
use App\Modules\MediaAndGalleries\Enums\GalleryAccessMode;
use App\Modules\MediaAndGalleries\Enums\GalleryAuthorizationKind;
use App\Modules\MediaAndGalleries\Exceptions\MediaAccessException;
use App\Modules\MediaAndGalleries\Models\Gallery;
use App\Modules\MediaAndGalleries\Models\GalleryGrant;
use App\Modules\MediaAndGalleries\Models\GallerySubject;
use App\Modules\MediaAndGalleries\Services\GalleryTheme;
use DateTimeImmutable;
use Illuminate\Support\Str;

final class EloquentGalleryAccess implements GalleryAccess
{
    public static function hashCapability(string $rawCapability): string
    {
        if (trim($rawCapability) === '') {
            throw new MediaAccessException('Capability credential cannot be empty.');
        }

        return hash('sha256', $rawCapability);
    }

    public function generateUniqueShareReference(): string
    {
        do {
            $candidate = 'sh_'.bin2hex(random_bytes(12));
        } while (GalleryGrant::query()->where('share_reference', $candidate)->exists());

        return $candidate;
    }

    public function issueGuestGrant(
        string $agencyId,
        string $galleryId,
        string $subjectId,
        string $rawCapability,
        string $allowedMode = 'both',
        ?bool $downloadAllowed = null,
        ?bool $watermarkRequired = null,
        ?DateTimeImmutable $expiresAt = null,
        ?string $shareReference = null,
    ): GalleryGrant {
        $gallery = Gallery::query()
            ->where('agency_id', $agencyId)
            ->where('id', $galleryId)
            ->first();

        if ($gallery === null) {
            throw new MediaAccessException('Gallery does not exist for the target agency.');
        }

        $subject = GallerySubject::query()
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $galleryId)
            ->where('id', $subjectId)
            ->where('subject_type', 'guest')
            ->where('status', 'active')
            ->first();

        if ($subject === null) {
            throw new MediaAccessException('Active guest subject does not exist in target gallery.');
        }

        $resolvedShareReference = $shareReference !== null && trim($shareReference) !== ''
            ? trim($shareReference)
            : $this->generateUniqueShareReference();

        return GalleryGrant::query()->create([
            'agency_id' => $agencyId,
            'gallery_id' => $galleryId,
            'subject_id' => $subjectId,
            'authorization_kind' => GalleryAuthorizationKind::Guest->value,
            'allowed_mode' => $allowedMode,
            'share_reference' => $resolvedShareReference,
            'token_hash' => self::hashCapability($rawCapability),
            'download_allowed' => $downloadAllowed ?? (bool) $gallery->download_allowed_default,
            'watermark_required' => $watermarkRequired ?? (bool) $gallery->watermark_required_default,
            'lifecycle_generation' => (int) $gallery->lifecycle_generation,
            'expires_at' => $expiresAt,
        ]);
    }

    /**
     * @return array{
     *     grant: GalleryGrant,
     *     gallery: Gallery,
     *     fullContext: ?GalleryAccessContext,
     *     personalizedContext: ?GalleryAccessContext,
     *     context: ?GalleryAccessContext
     * }
     */
    public function authorizeByShareCredential(
        string $shareReference,
        string $rawCapability,
        ?GalleryAccessMode $requestedMode = null,
    ): array {
        $normalizedRef = trim($shareReference);
        if ($normalizedRef === '' || ! Str::isMatch('/^[A-Za-z0-9_-]{12,64}$/', $normalizedRef)) {
            throw new MediaAccessException('Gallery share reference is invalid.');
        }

        $digest = self::hashCapability($rawCapability);

        $grant = GalleryGrant::query()
            ->where('share_reference', $normalizedRef)
            ->where('authorization_kind', GalleryAuthorizationKind::Guest->value)
            ->first();

        if ($grant === null || ! hash_equals((string) $grant->token_hash, $digest)) {
            throw new MediaAccessException('Gallery share credential is invalid.');
        }

        return $this->authorizeResolvedShareGrant($grant, $requestedMode, touchUsage: true);
    }

    /**
     * @return array{
     *     grant: GalleryGrant,
     *     gallery: Gallery,
     *     fullContext: ?GalleryAccessContext,
     *     personalizedContext: ?GalleryAccessContext,
     *     context: ?GalleryAccessContext
     * }
     */
    public function authorizeShareSessionGrant(
        string $shareReference,
        string $grantId,
        string $agencyId,
        string $galleryId,
        string $tokenHash,
        ?GalleryAccessMode $requestedMode = null,
    ): array {
        $grant = GalleryGrant::query()
            ->where('id', $grantId)
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $galleryId)
            ->where('share_reference', $shareReference)
            ->where('authorization_kind', GalleryAuthorizationKind::Guest->value)
            ->first();

        if ($grant === null || ! hash_equals((string) $grant->token_hash, $tokenHash)) {
            throw new MediaAccessException('Gallery share session is no longer valid.');
        }

        return $this->authorizeResolvedShareGrant($grant, $requestedMode, touchUsage: false);
    }

    /**
     * @return array{
     *     grant: GalleryGrant,
     *     gallery: Gallery,
     *     fullContext: ?GalleryAccessContext,
     *     personalizedContext: ?GalleryAccessContext,
     *     context: ?GalleryAccessContext
     * }
     */
    private function authorizeResolvedShareGrant(
        GalleryGrant $grant,
        ?GalleryAccessMode $requestedMode,
        bool $touchUsage,
    ): array {
        if ($requestedMode !== null) {
            [$gallery] = $this->validateActiveGrant($grant, $requestedMode, null);
            if ($touchUsage) {
                $grant->forceFill(['last_used_at' => now()])->save();
            }
            $context = $this->buildGuestContext($grant, $gallery, $requestedMode);

            return [
                'grant' => $grant,
                'gallery' => $gallery,
                'fullContext' => $requestedMode === GalleryAccessMode::Full ? $context : null,
                'personalizedContext' => $requestedMode === GalleryAccessMode::Personalized ? $context : null,
                'context' => $context,
            ];
        }

        $gallery = null;
        $fullContext = null;
        $personalizedContext = null;
        $lastException = null;

        foreach ([GalleryAccessMode::Full, GalleryAccessMode::Personalized] as $mode) {
            try {
                [$validatedGallery] = $this->validateActiveGrant($grant, $mode, null);
                $gallery = $validatedGallery;
                $ctx = $this->buildGuestContext($grant, $validatedGallery, $mode);
                if ($mode === GalleryAccessMode::Full) {
                    $fullContext = $ctx;
                } else {
                    $personalizedContext = $ctx;
                }
            } catch (MediaAccessException $e) {
                $lastException = $e;
            }
        }

        if ($gallery === null || ($fullContext === null && $personalizedContext === null)) {
            throw $lastException;
        }

        if ($touchUsage) {
            $grant->forceFill(['last_used_at' => now()])->save();
        }

        return [
            'grant' => $grant,
            'gallery' => $gallery,
            'fullContext' => $fullContext,
            'personalizedContext' => $personalizedContext,
            'context' => $fullContext ?? $personalizedContext,
        ];
    }

    private function buildGuestContext(
        GalleryGrant $grant,
        Gallery $gallery,
        GalleryAccessMode $mode,
    ): GalleryAccessContext {
        return new GalleryAccessContext(
            agencyId: (string) $grant->agency_id,
            galleryId: (string) $grant->gallery_id,
            subjectId: (string) $grant->subject_id,
            authorizationKind: GalleryAuthorizationKind::from((string) $grant->authorization_kind),
            authorizationId: (string) $grant->id,
            accessMode: $mode,
            lifecycleGeneration: (int) $gallery->lifecycle_generation,
            downloadAllowed: (bool) $grant->download_allowed,
            watermarkRequired: (bool) $grant->watermark_required,
            expiresAt: $grant->expires_at,
            principalId: null,
        );
    }

    public function authorizeByCapabilityToken(
        string $agencyId,
        string $galleryId,
        string $rawCapability,
        GalleryAccessMode $requestedMode,
    ): GalleryAccessContext {
        $digest = self::hashCapability($rawCapability);

        $grant = GalleryGrant::query()
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $galleryId)
            ->where('authorization_kind', GalleryAuthorizationKind::Guest->value)
            ->where('token_hash', $digest)
            ->first();

        if ($grant === null) {
            throw new MediaAccessException('Gallery access grant is invalid for this gallery.');
        }

        return $this->authorizeGrant($grant, $requestedMode, null);
    }

    public function authorize(GalleryAccessRequest $request): GalleryAccessContext
    {
        if ($request->authorizationKind === GalleryAuthorizationKind::Account) {
            // ADR-004 / Q-05 gate remains deferred until joint product/architecture clarification.
            throw new MediaAccessException('Registered client account gallery authorization is not yet enabled.');
        }

        $grant = GalleryGrant::query()
            ->where('agency_id', $request->agencyId)
            ->where('gallery_id', $request->galleryId)
            ->where('subject_id', $request->subjectId)
            ->where('id', $request->authorizationId)
            ->where('authorization_kind', $request->authorizationKind->value)
            ->first();

        if ($grant === null) {
            throw new MediaAccessException('Gallery authorization grant was not found.');
        }

        return $this->authorizeGrant($grant, $request->requestedMode, $request->principalId);
    }

    public function assertSubjectEligible(GalleryAccessContext $context): void
    {
        if ($context->authorizationKind === GalleryAuthorizationKind::Account) {
            throw new MediaAccessException('Registered client account gallery authorization is not yet enabled.');
        }

        $grant = GalleryGrant::query()
            ->where('agency_id', $context->agencyId)
            ->where('gallery_id', $context->galleryId)
            ->where('subject_id', $context->subjectId)
            ->where('id', $context->authorizationId)
            ->where('authorization_kind', $context->authorizationKind->value)
            ->first();

        if ($grant === null) {
            throw new MediaAccessException('Gallery authorization grant was not found.');
        }

        $this->validateActiveGrant($grant, $context->accessMode, $context->lifecycleGeneration);
    }

    public function authorizedGalleryMetadata(string $agencyId, string $galleryId): ?array
    {
        $gallery = Gallery::query()
            ->where('agency_id', $agencyId)
            ->where('id', $galleryId)
            ->where('status', 'published')
            ->first();

        if ($gallery === null || $gallery->access_policy === 'disabled' || ($gallery->is_locked ?? false)
            || $gallery->expires_at?->lessThanOrEqualTo(now())) {
            return null;
        }

        return [
            'title' => (string) $gallery->title,
            'full_gallery_enabled' => (bool) $gallery->full_gallery_enabled,
            'face_recognition_enabled' => (bool) $gallery->face_recognition_enabled,
            'biometric_indexing_authorized' => (bool) $gallery->biometric_indexing_authorized,
            'expires_at' => $gallery->expires_at?->toIso8601String(),
            'theme' => GalleryTheme::normalize($gallery->theme ?? null),
        ];
    }

    private function authorizeGrant(
        GalleryGrant $grant,
        GalleryAccessMode $requestedMode,
        ?int $principalId,
    ): GalleryAccessContext {
        [$gallery] = $this->validateActiveGrant($grant, $requestedMode, null);

        $grant->forceFill(['last_used_at' => now()])->save();

        return new GalleryAccessContext(
            agencyId: (string) $grant->agency_id,
            galleryId: (string) $grant->gallery_id,
            subjectId: (string) $grant->subject_id,
            authorizationKind: GalleryAuthorizationKind::from((string) $grant->authorization_kind),
            authorizationId: (string) $grant->id,
            accessMode: $requestedMode,
            lifecycleGeneration: (int) $gallery->lifecycle_generation,
            downloadAllowed: (bool) $grant->download_allowed,
            watermarkRequired: (bool) $grant->watermark_required,
            expiresAt: $grant->expires_at,
            principalId: $principalId,
        );
    }

    /**
     * @return array{0: Gallery, 1: GallerySubject}
     */
    private function validateActiveGrant(
        GalleryGrant $grant,
        GalleryAccessMode $requestedMode,
        ?int $expectedGeneration,
    ): array {
        $now = now();

        if ($grant->revoked_at !== null) {
            throw new MediaAccessException('Gallery access grant has been revoked.');
        }

        if ($grant->expires_at !== null && $grant->expires_at->lessThanOrEqualTo($now)) {
            throw new MediaAccessException('Gallery access grant has expired.');
        }

        $allowedMode = (string) $grant->allowed_mode;
        if ($allowedMode !== 'both' && $allowedMode !== $requestedMode->value) {
            throw new MediaAccessException(sprintf('Grant does not permit [%s] gallery mode.', $requestedMode->value));
        }

        $agency = Agency::query()->where('id', $grant->agency_id)->first();
        if ($agency === null || $agency->status !== 'active') {
            throw new MediaAccessException('Agency is inactive or unavailable.');
        }

        $gallery = Gallery::query()
            ->where('agency_id', $grant->agency_id)
            ->where('id', $grant->gallery_id)
            ->first();

        if ($gallery === null || $gallery->status !== 'published' || $gallery->access_policy === 'disabled') {
            throw new MediaAccessException('Gallery is not published or access is disabled.');
        }

        if ($gallery->expires_at?->lessThanOrEqualTo($now)) {
            throw new MediaAccessException('Gallery access window has expired.');
        }

        if ((bool) ($gallery->is_locked ?? false)) {
            throw new MediaAccessException('This gallery is currently locked by the studio.');
        }

        if ($requestedMode === GalleryAccessMode::Full && ! $gallery->full_gallery_enabled) {
            throw new MediaAccessException('Full Gallery browsing is disabled for this gallery.');
        }

        if ($requestedMode === GalleryAccessMode::Personalized && ! $gallery->face_recognition_enabled) {
            throw new MediaAccessException('Personalized face search is disabled for this gallery.');
        }

        $subject = GallerySubject::query()
            ->where('agency_id', $grant->agency_id)
            ->where('gallery_id', $grant->gallery_id)
            ->where('id', $grant->subject_id)
            ->first();

        if ($subject === null || $subject->status !== 'active') {
            throw new MediaAccessException('Gallery subject is inactive or erased.');
        }

        $galleryGeneration = (int) $gallery->lifecycle_generation;
        if ((int) $grant->lifecycle_generation !== $galleryGeneration || (int) $subject->lifecycle_generation !== $galleryGeneration) {
            throw new MediaAccessException('Gallery authorization belongs to a stale lifecycle generation.');
        }

        if ($expectedGeneration !== null && $expectedGeneration !== $galleryGeneration) {
            throw new MediaAccessException('Gallery context lifecycle generation mismatch.');
        }

        return [$gallery, $subject];
    }
}
