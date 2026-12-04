<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Repositories;

use App\Modules\FaceRecognition\Contracts\ConsentLifecycle;
use App\Modules\FaceRecognition\Exceptions\BiometricAuthorizationException;
use App\Modules\FaceRecognition\Models\BiometricConsent;
use App\Modules\FaceRecognition\Models\TemporarySelfie;
use App\Modules\MediaAndGalleries\Contracts\GalleryAccess;
use App\Modules\MediaAndGalleries\DTOs\GalleryAccessContext;
use App\Modules\MediaAndGalleries\Enums\GalleryAccessMode;
use App\Modules\MediaAndGalleries\Exceptions\MediaAccessException;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

final class EloquentConsentLifecycle implements ConsentLifecycle
{
    public function __construct(
        private readonly GalleryAccess $galleryAccess,
    ) {}

    public function grantConsent(
        GalleryAccessContext $context,
        string $consentVersion,
        ?string $ipHash = null,
        ?string $userAgentDigest = null,
        ?DateTimeImmutable $expiresAt = null,
    ): BiometricConsent {
        try {
            $this->galleryAccess->assertSubjectEligible($context);
        } catch (MediaAccessException $e) {
            throw new BiometricAuthorizationException($e->getMessage(), 0, $e);
        }

        if ($context->accessMode !== GalleryAccessMode::Personalized) {
            throw new BiometricAuthorizationException('Personalized gallery mode is required to record biometric consent.');
        }

        $now = now();

        $existing = BiometricConsent::query()
            ->where('agency_id', $context->agencyId)
            ->where('gallery_id', $context->galleryId)
            ->where('subject_id', $context->subjectId)
            ->where('grant_id', $context->authorizationId)
            ->where('lifecycle_generation', $context->lifecycleGeneration)
            ->first();

        if ($existing !== null) {
            if ($existing->status !== 'granted') {
                throw new BiometricAuthorizationException('Consent in this lifecycle generation cannot be re-activated after withdrawal or erasure.');
            }

            return $existing;
        }

        return BiometricConsent::query()->create([
            'agency_id' => $context->agencyId,
            'gallery_id' => $context->galleryId,
            'subject_id' => $context->subjectId,
            'grant_id' => $context->authorizationId,
            'lifecycle_generation' => $context->lifecycleGeneration,
            'consent_version' => $consentVersion,
            'status' => 'granted',
            'ip_hash' => $ipHash,
            'user_agent_digest' => $userAgentDigest,
            'granted_at' => $now,
            'expires_at' => $expiresAt ?? $context->expiresAt,
        ]);
    }

    public function withdrawConsent(GalleryAccessContext $context): void
    {
        DB::transaction(function () use ($context): void {
            $now = now();

            BiometricConsent::query()
                ->where('agency_id', $context->agencyId)
                ->where('gallery_id', $context->galleryId)
                ->where('subject_id', $context->subjectId)
                ->where('grant_id', $context->authorizationId)
                ->where('status', 'granted')
                ->update([
                    'status' => 'withdrawn',
                    'withdrawn_at' => $now,
                    'updated_at' => $now,
                ]);

            TemporarySelfie::query()
                ->where('agency_id', $context->agencyId)
                ->where('gallery_id', $context->galleryId)
                ->where('subject_id', $context->subjectId)
                ->whereIn('status', ['staged', 'consumed'])
                ->update([
                    'status' => 'purged',
                    'purged_at' => $now,
                    'updated_at' => $now,
                ]);
        });
    }

    public function hasActiveConsent(GalleryAccessContext $context): bool
    {
        try {
            $this->assertActiveConsent($context);

            return true;
        } catch (BiometricAuthorizationException) {
            return false;
        }
    }

    public function assertActiveConsent(GalleryAccessContext $context): void
    {
        if ($context->accessMode !== GalleryAccessMode::Personalized) {
            throw new BiometricAuthorizationException('Personalized gallery mode is required for biometric access.');
        }

        try {
            $this->galleryAccess->assertSubjectEligible($context);
        } catch (MediaAccessException $e) {
            throw new BiometricAuthorizationException($e->getMessage(), 0, $e);
        }

        $now = now();

        $consent = BiometricConsent::query()
            ->where('agency_id', $context->agencyId)
            ->where('gallery_id', $context->galleryId)
            ->where('subject_id', $context->subjectId)
            ->where('grant_id', $context->authorizationId)
            ->where('lifecycle_generation', $context->lifecycleGeneration)
            ->where('status', 'granted')
            ->whereNull('withdrawn_at')
            ->first();

        if ($consent === null) {
            throw new BiometricAuthorizationException('Active biometric consent is required.');
        }

        if ($consent->expires_at !== null && $consent->expires_at->lessThanOrEqualTo($now)) {
            throw new BiometricAuthorizationException('Biometric consent has expired.');
        }
    }
}
