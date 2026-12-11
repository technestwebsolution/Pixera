<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Services;

use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantContext;
use App\Modules\MediaAndGalleries\Exceptions\MediaAccessException;
use App\Modules\MediaAndGalleries\Models\AssetVariant;
use App\Modules\MediaAndGalleries\Support\MediaDatabase;
use App\Modules\MediaAndGalleries\Support\MediaDatabase as DB;
use FilesystemIterator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Throwable;

final class ThumbnailCacheManager
{
    public function __construct(
        private readonly PrivateMediaValidator $mediaValidator,
    ) {}

    public function cacheRootRelative(): string
    {
        return trim((string) config('media.storage.thumbnail_directory', 'media-cache'), '/');
    }

    public function diskName(): string
    {
        return (string) config('media.storage.private_disk', 'local');
    }

    public function buildRelativePath(
        string $agencyId,
        string $storageObjectId,
        int $assetVersion,
        string $variant,
        string $extension,
    ): string {
        return sprintf(
            '%s/%s/%s/v%d/%s.%s',
            $this->cacheRootRelative(),
            $agencyId,
            $storageObjectId,
            $assetVersion,
            $variant,
            $extension,
        );
    }

    public function assertDiskReserveAvailable(): void
    {
        $disk = $this->diskName();
        $root = Storage::disk($disk)->path($this->cacheRootRelative());
        if (! is_dir($root)) {
            @mkdir($root, 0750, true);
        }

        $targetPath = is_dir($root) ? $root : Storage::disk($disk)->path('');
        $freeBytes = @disk_free_space($targetPath);
        $minReserve = max(0, (int) config('media.thumbnail_cache.min_free_disk_bytes', 21474836480));

        if ($freeBytes !== false && $freeBytes < $minReserve) {
            throw new MediaAccessException('Private thumbnail generation paused due to disk-space reserve threshold.');
        }
    }

    public function recordCacheHit(AssetVariant $variant): void
    {
        Cache::increment(DB::cacheKey('pixera:media:cache_hits'));
        AssetVariant::query()
            ->where('agency_id', $variant->agency_id)
            ->where('id', $variant->id)
            ->increment('access_count', 1, [
                'last_accessed_at' => now(),
                'updated_at' => now(),
            ]);
    }

    public function recordCacheMiss(): void
    {
        Cache::increment(DB::cacheKey('pixera:media:cache_misses'));
    }

    /**
     * @return array{hits: int, misses: int, ready_total_bytes: int}
     */
    public function cacheMetrics(): array
    {
        return [
            'hits' => (int) Cache::get(DB::cacheKey('pixera:media:cache_hits'), 0),
            'misses' => (int) Cache::get(DB::cacheKey('pixera:media:cache_misses'), 0),
            'ready_total_bytes' => $this->readyTotalBytes(),
        ];
    }

    /**
     * @return array{evicted: int, reclaimed_bytes: int}
     */
    public function evictIfNeeded(string $agencyId, ?string $protectedVariantId = null): array
    {
        /** @var array{evicted: int, reclaimed_bytes: int} $result */
        $result = Cache::lock(DB::cacheKey('pixera:media:cache_evict'), 30)->block(10, function () use ($agencyId, $protectedVariantId): array {
            $maxAgencyBytes = max(0, (int) config('media.thumbnail_cache.max_agency_bytes', 2147483648));
            $maxTotalBytes = max(0, (int) config('media.thumbnail_cache.max_total_bytes', 21474836480));
            $minEvictionAgeSeconds = max(0, (int) config('media.thumbnail_cache.min_eviction_age_seconds', 30));
            $cooldownCutoff = $minEvictionAgeSeconds > 0 ? now()->subSeconds($minEvictionAgeSeconds) : null;

            $evicted = 0;
            $reclaimed = 0;

            $agencyBytes = $this->readyBytesForAgency($agencyId);
            if ($maxAgencyBytes > 0 && $agencyBytes > $maxAgencyBytes) {
                $candidates = AssetVariant::query()
                    ->where('agency_id', $agencyId)
                    ->where('status', 'ready')
                    ->when($protectedVariantId !== null, static fn ($q) => $q->where('id', '!=', $protectedVariantId))
                    ->when($cooldownCutoff !== null, static fn ($q) => $q->where(static function ($ageQuery) use ($cooldownCutoff): void {
                        $ageQuery->whereNull('last_accessed_at')
                            ->where('created_at', '<=', $cooldownCutoff)
                            ->orWhere('last_accessed_at', '<=', $cooldownCutoff);
                    }))
                    ->orderBy('last_accessed_at')
                    ->orderBy('created_at')
                    ->orderBy('id')
                    ->get();

                foreach ($candidates as $candidate) {
                    if ($agencyBytes <= $maxAgencyBytes) {
                        break;
                    }
                    $bytes = (int) $candidate->byte_size;
                    if ($this->evictVariant($candidate, 'evicted')) {
                        $evicted++;
                        $reclaimed += $bytes;
                        $agencyBytes = max(0, $agencyBytes - $bytes);
                    }
                }
            }

            $totalBytes = $this->readyTotalBytes();
            if ($maxTotalBytes > 0 && $totalBytes > $maxTotalBytes) {
                $candidates = AssetVariant::query()
                    ->where('status', 'ready')
                    ->when($protectedVariantId !== null, static fn ($q) => $q->where('id', '!=', $protectedVariantId))
                    ->when($cooldownCutoff !== null, static fn ($q) => $q->where(static function ($ageQuery) use ($cooldownCutoff): void {
                        $ageQuery->whereNull('last_accessed_at')
                            ->where('created_at', '<=', $cooldownCutoff)
                            ->orWhere('last_accessed_at', '<=', $cooldownCutoff);
                    }))
                    ->orderBy('last_accessed_at')
                    ->orderBy('created_at')
                    ->orderBy('id')
                    ->get();

                foreach ($candidates as $candidate) {
                    if ($totalBytes <= $maxTotalBytes) {
                        break;
                    }
                    $bytes = (int) $candidate->byte_size;
                    if ($this->evictVariant($candidate, 'evicted')) {
                        $evicted++;
                        $reclaimed += $bytes;
                        $totalBytes = max(0, $totalBytes - $bytes);
                    }
                }
            }

            return [
                'evicted' => $evicted,
                'reclaimed_bytes' => $reclaimed,
            ];
        });

        return $result;
    }

    public function invalidateObjectVersions(string $agencyId, string $storageObjectId, ?int $keepVersion = null): int
    {
        $query = AssetVariant::query()
            ->where('agency_id', $agencyId)
            ->where('storage_object_id', $storageObjectId)
            ->where('status', 'ready');

        if ($keepVersion !== null) {
            $query->where('asset_version', '!=', $keepVersion);
        }

        $count = 0;
        foreach ($query->get() as $variant) {
            if ($this->evictVariant($variant, 'invalidated')) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * @return array{removed_temp_files: int, removed_orphan_files: int, corrected_stale_rows: int}
     */
    public function reconcileOrphanCacheFiles(int $abandonedTempAgeSeconds = 900): array
    {
        $disk = $this->diskName();
        $relativeRoot = $this->cacheRootRelative();
        if (MediaDatabase::tenantEnabled()) {
            $relativeRoot .= '/'.app(TenantContext::class)->agency();
        }
        $cacheRoot = Storage::disk($disk)->path($relativeRoot);
        $diskRoot = Storage::disk($disk)->path('');

        $removedTemp = 0;
        $removedOrphans = 0;
        $correctedRows = 0;

        if (is_dir($cacheRoot) && is_dir($diskRoot)) {
            $canonicalDiskRoot = realpath($diskRoot);
            $canonicalCacheRoot = realpath($cacheRoot);

            if ($canonicalDiskRoot !== false && $canonicalCacheRoot !== false) {
                $readyPaths = AssetVariant::query()
                    ->where('status', 'ready')
                    ->pluck('storage_path')
                    ->map(static fn (mixed $p): string => str_replace('\\', '/', (string) $p))
                    ->flip()
                    ->all();

                $iterator = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($canonicalCacheRoot, FilesystemIterator::SKIP_DOTS),
                    RecursiveIteratorIterator::CHILD_FIRST,
                );

                $cutoff = time() - max(0, $abandonedTempAgeSeconds);

                foreach ($iterator as $entry) {
                    if (! $entry instanceof SplFileInfo || $entry->isLink()) {
                        continue;
                    }
                    if (! $entry->isFile()) {
                        continue;
                    }

                    $fullPath = $entry->getPathname();
                    $normalizedFull = str_replace('\\', '/', $fullPath);
                    $normalizedRoot = rtrim(str_replace('\\', '/', $canonicalDiskRoot), '/').'/';
                    if (! str_starts_with($normalizedFull, $normalizedRoot)) {
                        continue;
                    }

                    $relPath = substr($normalizedFull, strlen($normalizedRoot));
                    $basename = $entry->getFilename();

                    if (str_starts_with($basename, '.tmp-')) {
                        if ($entry->getMTime() <= $cutoff && @unlink($fullPath)) {
                            $removedTemp++;
                        }

                        continue;
                    }

                    if (! isset($readyPaths[$relPath]) && @unlink($fullPath)) {
                        $removedOrphans++;
                    }
                }
            }
        }

        foreach (AssetVariant::query()->where('status', 'ready')->get() as $variant) {
            try {
                $this->mediaValidator->resolveContainedPath((string) $variant->disk, (string) $variant->storage_path);
            } catch (Throwable) {
                $variant->forceFill(['status' => 'evicted'])->save();
                $correctedRows++;
            }
        }

        return [
            'removed_temp_files' => $removedTemp,
            'removed_orphan_files' => $removedOrphans,
            'corrected_stale_rows' => $correctedRows,
        ];
    }

    public function readyBytesForAgency(string $agencyId): int
    {
        return (int) DB::table('asset_variants')
            ->where('agency_id', $agencyId)
            ->where('status', 'ready')
            ->sum('byte_size');
    }

    public function readyTotalBytes(): int
    {
        return (int) DB::table('asset_variants')
            ->where('status', 'ready')
            ->sum('byte_size');
    }

    private function evictVariant(AssetVariant $variant, string $targetStatus): bool
    {
        if (! $this->deletePhysicalVariantFile((string) $variant->disk, (string) $variant->storage_path)) {
            return false;
        }

        $variant->forceFill([
            'status' => $targetStatus,
        ])->save();

        return true;
    }

    private function deletePhysicalVariantFile(string $disk, string $relativePath): bool
    {
        try {
            $full = $this->mediaValidator->resolveContainedPath($disk, $relativePath);
        } catch (Throwable) {
            $root = Storage::disk($disk)->path('');
            $canonicalRoot = realpath($root);
            if ($canonicalRoot !== false && ! str_contains($relativePath, '..') && ! str_contains($relativePath, "\0")) {
                $candidate = $canonicalRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
                if (! file_exists($candidate) && ! is_link($candidate)) {
                    return true;
                }
            }

            return false;
        }

        $unlinked = @unlink($full);
        clearstatcache(true, $full);

        return $unlinked && ! file_exists($full);
    }
}
