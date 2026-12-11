<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Services;

use App\Modules\FaceRecognition\Contracts\BiometricTempCleanup;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantContext;
use App\Modules\MediaAndGalleries\Contracts\PrivateFileUnlinker;
use App\Modules\MediaAndGalleries\Models\MediaUploadIntent;
use App\Modules\MediaAndGalleries\Models\StorageOAuthState;
use App\Modules\MediaAndGalleries\Support\MediaDatabase;
use FilesystemIterator;
use Illuminate\Support\Facades\Storage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Throwable;

final class PhysicalFileCleanupService implements PrivateFileUnlinker
{
    public const int DEFAULT_MAX_ATTEMPTS = 5;

    public function __construct(
        private readonly PrivateMediaValidator $mediaValidator,
        private readonly ?ThumbnailCacheManager $cacheManager = null,
    ) {}

    public function deleteContainedFile(string $disk, string $relativePath): array
    {
        return $this->unlinkContainedFile($disk, $relativePath);
    }

    public function purgeSubjectSelfies(string $agencyId, string $galleryId, string $subjectId): void
    {
        $biometricCleanup = app()->bound(BiometricTempCleanup::class)
            ? app(BiometricTempCleanup::class)
            : null;
        $biometricCleanup?->purgeSubjectSelfies($agencyId, $galleryId, $subjectId);
    }

    /**
     * @return array{attempted: int, verified: int, failed: int}
     */
    public function retryFailedSelfieCleanups(?string $agencyId = null, int $maxAttempts = self::DEFAULT_MAX_ATTEMPTS): array
    {
        $biometricCleanup = app()->bound(BiometricTempCleanup::class)
            ? app(BiometricTempCleanup::class)
            : null;

        return $biometricCleanup?->retryFailedSelfieCleanups($agencyId, $maxAttempts) ?? [
            'attempted' => 0,
            'verified' => 0,
            'failed' => 0,
        ];
    }

    public function purgeUploadTempFile(MediaUploadIntent $intent): bool
    {
        if (! is_string($intent->temp_disk) || trim($intent->temp_disk) === '' || ! is_string($intent->temp_storage_path) || trim($intent->temp_storage_path) === '') {
            $intent->forceFill(['cleanup_status' => 'not_needed'])->save();

            return true;
        }

        $intent->forceFill([
            'cleanup_status' => 'cleanup_pending',
            'cleanup_attempts' => $intent->cleanup_attempts + 1,
        ])->save();

        [$deleted, $errorCode] = $this->unlinkContainedFile((string) $intent->temp_disk, (string) $intent->temp_storage_path);

        if ($deleted) {
            $intent->forceFill([
                'cleanup_status' => 'cleanup_verified',
                'last_error_code' => null,
            ])->save();

            return true;
        }

        $intent->forceFill([
            'cleanup_status' => 'cleanup_failed',
            'last_error_code' => $errorCode,
        ])->save();

        return false;
    }

    /**
     * @return array{attempted: int, verified: int, failed: int}
     */
    public function retryAbandonedUploadCleanups(?string $agencyId = null, int $maxAttempts = self::DEFAULT_MAX_ATTEMPTS): array
    {
        $now = now();
        $intents = MediaUploadIntent::query()
            ->when($agencyId !== null, static fn ($q) => $q->where('agency_id', $agencyId))
            ->whereNotNull('temp_storage_path')
            ->where('cleanup_attempts', '<', max(1, $maxAttempts))
            ->where(function ($q) use ($now): void {
                $q->whereIn('cleanup_status', ['deletion_requested', 'cleanup_pending', 'cleanup_failed'])
                    ->orWhere(function ($expired) use ($now): void {
                        // Never delete an active 'uploading' staging file before expiry; only expire/abandon past deadline.
                        $expired->whereIn('status', ['pending', 'uploading'])
                            ->whereNotNull('expires_at')
                            ->where('expires_at', '<=', $now);
                    });
            })
            ->get();

        $attempted = 0;
        $verified = 0;
        $failed = 0;

        foreach ($intents as $intent) {
            $attempted++;
            if (in_array($intent->status, ['pending', 'uploading'], true) && $intent->expires_at !== null && $intent->expires_at->lessThanOrEqualTo($now)) {
                $intent->forceFill([
                    'status' => 'abandoned',
                    'cleanup_status' => 'deletion_requested',
                ])->save();
            }

            if ($this->purgeUploadTempFile($intent)) {
                $verified++;
            } else {
                $failed++;
            }
        }

        return [
            'attempted' => $attempted,
            'verified' => $verified,
            'failed' => $failed,
        ];
    }

    public function purgeExpiredTempFiles(?int $maxAgeSeconds = null): int
    {
        $disk = (string) config('media.storage.private_disk', 'local');
        $tempRelRoot = MediaDatabase::tempDirectory();
        $tempDir = Storage::disk($disk)->path($tempRelRoot);

        if (! is_dir($tempDir)) {
            return 0;
        }

        $canonicalRoot = realpath($tempDir);
        if ($canonicalRoot === false) {
            return 0;
        }

        $ttl = max(60, $maxAgeSeconds ?? (int) config('media.thumbnail_cache.temp_max_age_seconds', 3600));
        $cutoff = time() - $ttl;
        $deleted = 0;

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($canonicalRoot, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $entry) {
            if (! $entry instanceof SplFileInfo || $entry->isLink() || ! $entry->isFile()) {
                continue;
            }
            if ($entry->getMTime() > $cutoff) {
                continue;
            }

            $fullPath = $entry->getPathname();
            $normalizedRoot = rtrim(str_replace('\\', '/', $canonicalRoot), '/').'/';
            $normalizedFile = str_replace('\\', '/', $fullPath);
            if (! str_starts_with($normalizedFile, $normalizedRoot)) {
                continue;
            }

            if (@unlink($fullPath)) {
                clearstatcache(true, $fullPath);
                if (! file_exists($fullPath)) {
                    $deleted++;
                }
            }
        }

        return $deleted;
    }

    /**
     * @return array{
     *   selfies: array{attempted: int, verified: int, failed: int},
     *   uploads: array{attempted: int, verified: int, failed: int},
     *   expired_temp_files: int,
     *   cache_reconciliation: array{removed_temp_files: int, removed_orphan_files: int, corrected_stale_rows: int}
     * }
     */
    public function runScheduledCleanup(?string $agencyId = null): array
    {
        if (MediaDatabase::tenantEnabled()) {
            $context = app(TenantContext::class);
            if (! $context->hasSelection()) {
                return app(MediaTenantOperations::class)->sum(fn ($agency) => $this->runScheduledCleanup($agency), $agencyId, true) + ['selfies' => ['attempted' => 0, 'verified' => 0, 'failed' => 0], 'uploads' => ['attempted' => 0, 'verified' => 0, 'failed' => 0], 'expired_temp_files' => 0, 'expired_oauth_states' => 0, 'cache_reconciliation' => ['removed_temp_files' => 0, 'removed_orphan_files' => 0, 'corrected_stale_rows' => 0]];
            }
            abort_if($agencyId !== null && $agencyId !== $context->agency(), 409);
            $agencyId = $context->agency();
        }
        $selfies = $this->retryFailedSelfieCleanups($agencyId);
        $uploads = $this->retryAbandonedUploadCleanups($agencyId);
        $expiredTemp = $this->purgeExpiredTempFiles();
        $cache = $this->cacheManager !== null
            ? $this->cacheManager->reconcileOrphanCacheFiles()
            : ['removed_temp_files' => 0, 'removed_orphan_files' => 0, 'corrected_stale_rows' => 0];

        $expiredOAuth = $this->purgeExpiredOAuthStates();

        return [
            'selfies' => $selfies,
            'uploads' => $uploads,
            'expired_temp_files' => $expiredTemp,
            'expired_oauth_states' => $expiredOAuth,
            'cache_reconciliation' => $cache,
        ];
    }

    public function purgeExpiredOAuthStates(): int
    {
        $retention = max(60, (int) config('media.google_drive.oauth_state_retention_seconds', 86400));
        $cutoff = now()->subSeconds($retention);

        return StorageOAuthState::query()
            ->where(function ($q) use ($cutoff): void {
                $q->whereNotNull('consumed_at')->where('consumed_at', '<=', $cutoff);
            })
            ->orWhere('expires_at', '<=', $cutoff)
            ->delete();
    }

    /**
     * @return array{0: bool, 1: ?string}
     */
    private function unlinkContainedFile(string $disk, string $relativePath): array
    {
        try {
            $resolved = $this->mediaValidator->resolveContainedPath($disk, $relativePath);
        } catch (Throwable) {
            // Confirm safely whether target is simply already absent vs unsafe path traversal.
            $root = Storage::disk($disk)->path('');
            $canonicalRoot = realpath($root);
            if ($canonicalRoot !== false
                && ! str_contains($relativePath, "\0")
                && ! str_starts_with($relativePath, '/')
                && ! str_starts_with($relativePath, '\\')
                && preg_match('/\A[A-Za-z]:/', $relativePath) !== 1) {
                $segments = explode('/', str_replace('\\', '/', $relativePath));
                $safeSegments = true;
                foreach ($segments as $segment) {
                    if ($segment === '' || $segment === '.' || $segment === '..') {
                        $safeSegments = false;
                        break;
                    }
                }
                if ($safeSegments) {
                    $candidate = $canonicalRoot.DIRECTORY_SEPARATOR.implode(DIRECTORY_SEPARATOR, $segments);
                    if (! file_exists($candidate) && ! is_link($candidate)) {
                        return [true, null];
                    }
                }
            }

            return [false, 'invalid_or_uncontained_path'];
        }

        $unlinked = @unlink($resolved);
        clearstatcache(true, $resolved);

        if (! $unlinked || file_exists($resolved)) {
            return [false, 'physical_unlink_failed'];
        }

        return [true, null];
    }
}
