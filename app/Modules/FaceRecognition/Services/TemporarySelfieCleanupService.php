<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Services;

use App\Modules\FaceRecognition\Contracts\BiometricTempCleanup;
use App\Modules\FaceRecognition\Models\FaceSearchSession;
use App\Modules\FaceRecognition\Models\TemporarySelfie;
use App\Modules\MediaAndGalleries\Contracts\PrivateFileUnlinker;

/**
 * M07 owner of TemporarySelfie physical deletion tracking and verified recovery,
 * delegating disk containment & unlink to M06 PrivateFileUnlinker.
 */
final class TemporarySelfieCleanupService implements BiometricTempCleanup
{
    public const int DEFAULT_MAX_ATTEMPTS = 5;

    public function __construct(
        private readonly PrivateFileUnlinker $unlinker,
    ) {}

    public function purgeSubjectSelfies(string $agencyId, string $galleryId, string $subjectId): void
    {
        $selfies = TemporarySelfie::query()
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $galleryId)
            ->where('subject_id', $subjectId)
            ->where('status', 'purged')
            ->whereIn('physical_cleanup_status', ['not_requested', 'deletion_requested', 'cleanup_pending', 'cleanup_failed'])
            ->get();

        foreach ($selfies as $selfie) {
            $this->purgeTemporarySelfie($selfie);
        }
    }

    public function purgeGrantSelfies(string $agencyId, string $galleryId, string $subjectId, string $grantId): void
    {
        $selfies = TemporarySelfie::query()
            ->where('agency_id', $agencyId)
            ->where('gallery_id', $galleryId)
            ->where('subject_id', $subjectId)
            ->where('grant_id', $grantId)
            ->where('status', 'purged')
            ->whereIn('physical_cleanup_status', ['not_requested', 'deletion_requested', 'cleanup_pending', 'cleanup_failed'])
            ->get();

        foreach ($selfies as $selfie) {
            $this->purgeTemporarySelfie($selfie);
        }
    }

    public function purgeTemporarySelfie(TemporarySelfie $selfie): bool
    {
        $selfie->forceFill([
            'physical_cleanup_status' => 'cleanup_pending',
            'cleanup_attempts' => $selfie->cleanup_attempts + 1,
        ])->save();

        [$deleted, $errorCode] = $this->unlinker->deleteContainedFile((string) $selfie->disk, (string) $selfie->storage_path);

        if ($deleted) {
            $selfie->forceFill([
                'physical_cleanup_status' => 'cleanup_verified',
                'cleanup_last_error' => null,
                'cleanup_verified_at' => now(),
            ])->save();

            return true;
        }

        $selfie->forceFill([
            'physical_cleanup_status' => 'cleanup_failed',
            'cleanup_last_error' => $errorCode,
        ])->save();

        return false;
    }

    /**
     * @return array{attempted: int, verified: int, failed: int}
     */
    public function retryFailedSelfieCleanups(?string $agencyId = null, int $maxAttempts = self::DEFAULT_MAX_ATTEMPTS): array
    {
        $now = now();

        // Mark expired unpurged temporary selfies as purged so scheduled cleanup reclaims them durably.
        $expiredQuery = TemporarySelfie::query()
            ->whereIn('status', ['staged', 'consumed'])
            ->where('expires_at', '<=', $now);
        if ($agencyId !== null) {
            $expiredQuery->where('agency_id', $agencyId);
        }
        $expiredQuery->update([
            'status' => 'purged',
            'physical_cleanup_status' => 'deletion_requested',
            'purged_at' => $now,
            'updated_at' => $now,
        ]);

        $query = TemporarySelfie::query()
            ->where('status', 'purged')
            ->whereIn('physical_cleanup_status', ['not_requested', 'deletion_requested', 'cleanup_pending', 'cleanup_failed'])
            ->where('cleanup_attempts', '<', max(1, $maxAttempts));

        if ($agencyId !== null) {
            $query->where('agency_id', $agencyId);
        }

        $attempted = 0;
        $verified = 0;
        $failed = 0;

        foreach ($query->get() as $selfie) {
            $attempted++;
            if ($this->purgeTemporarySelfie($selfie)) {
                $verified++;
            } else {
                $failed++;
            }
        }

        // Scrub search idempotency digests for cancelled or expired sessions so biometric digests follow explicit retention.
        $digestQuery = FaceSearchSession::query()
            ->whereNotNull('selfie_digest')
            ->where(function ($q) use ($now): void {
                $q->where('status', 'cancelled')
                    ->orWhereNotNull('cancelled_at')
                    ->orWhere(function ($expired) use ($now): void {
                        $expired->whereNotNull('expires_at')->where('expires_at', '<=', $now);
                    });
            });

        if ($agencyId !== null) {
            $digestQuery->where('agency_id', $agencyId);
        }

        $digestQuery->update([
            'selfie_digest' => null,
            'updated_at' => $now,
        ]);

        return [
            'attempted' => $attempted,
            'verified' => $verified,
            'failed' => $failed,
        ];
    }
}
