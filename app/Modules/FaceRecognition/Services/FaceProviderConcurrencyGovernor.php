<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Services;

use App\Modules\FaceRecognition\DTOs\ProviderPermit;
use App\Modules\FaceRecognition\Exceptions\FaceProviderException;
use App\Modules\FaceRecognition\Models\FaceProviderConcurrencyLease;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\FileStore;
use Illuminate\Cache\NullStore;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Distributed provider-account concurrency and request-rate governor enforcing SightRadar's
 * documented 10 in-flight slot ceiling (proposed allocation: 2 indexing / 6 search / 2 headroom)
 * and 50 req/sec per API key cap across concurrent Horizon workers.
 */
final class FaceProviderConcurrencyGovernor
{
    public function acquirePermit(
        string $provider,
        string $providerAccountNamespace,
        string $pool = 'indexing',
        ?string $agencyId = null,
        ?string $workIntentId = null,
        ?int $leaseTtlSeconds = null,
    ): ProviderPermit {
        $slotLimit = $this->poolLimit($pool);
        $minSafeTtl = max(
            15,
            (int) config('services.sightradar.connect_timeout', 10)
            + (int) config('services.sightradar.timeout', 30)
            + 15,
        );
        $ttl = max($minSafeTtl, $leaseTtlSeconds ?? (int) config('face_recognition.concurrency.lease_ttl_seconds', 90));

        $leaseNonce = bin2hex(random_bytes(24));
        $now = now();
        $expiresAt = $now->copy()->addSeconds($ttl);

        for ($slot = 1; $slot <= $slotLimit; $slot++) {
            FaceProviderConcurrencyLease::query()->insertOrIgnore([
                'id' => (string) Str::uuid(),
                'provider' => $provider,
                'provider_account_namespace' => $providerAccountNamespace,
                'pool' => $pool,
                'slot_number' => $slot,
                'owner_token' => null,
                'agency_id' => null,
                'work_intent_id' => null,
                'leased_until' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $permit = DB::transaction(function () use (
                $provider,
                $providerAccountNamespace,
                $pool,
                $slot,
                $leaseNonce,
                $agencyId,
                $workIntentId,
                $now,
                $expiresAt,
            ): ?ProviderPermit {
                $existing = FaceProviderConcurrencyLease::query()
                    ->where('provider', $provider)
                    ->where('provider_account_namespace', $providerAccountNamespace)
                    ->where('pool', $pool)
                    ->where('slot_number', $slot)
                    ->lockForUpdate()
                    ->first();

                if ($existing === null) {
                    return null;
                }

                $claimed = FaceProviderConcurrencyLease::query()
                    ->where('id', $existing->id)
                    ->where(function ($q) use ($now): void {
                        $q->whereNull('owner_token')
                            ->orWhereNull('leased_until')
                            ->orWhere('leased_until', '<=', $now);
                    })
                    ->update([
                        'owner_token' => $leaseNonce,
                        'agency_id' => $agencyId,
                        'work_intent_id' => $workIntentId,
                        'leased_until' => $expiresAt,
                        'updated_at' => $now,
                    ]);

                if ($claimed !== 1) {
                    return null;
                }

                return new ProviderPermit(
                    leaseId: (string) $existing->id,
                    provider: $provider,
                    providerAccountNamespace: $providerAccountNamespace,
                    pool: $pool,
                    slotNumber: $slot,
                    ownerToken: $leaseNonce,
                );
            });

            if ($permit !== null) {
                try {
                    // Validate RPS headroom once slot permit is granted so busy polling never exhausts RPS;
                    // individual outbound HTTP requests consume RPS ticks via consumeRequestRateSlot().
                    $this->enforcePerKeyRateLimit($provider, $providerAccountNamespace, false);
                } catch (\Throwable $e) {
                    $this->releasePermit($permit);

                    throw $e;
                }

                return $permit;
            }
        }

        throw FaceProviderException::rateLimited('provider_concurrency_pool_busy');
    }

    public function acquirePermitWithBoundedWait(
        string $provider,
        string $providerAccountNamespace,
        string $pool = 'search',
        ?string $agencyId = null,
        ?string $workIntentId = null,
        ?int $leaseTtlSeconds = null,
        ?int $maxWaitMs = null,
        ?int $pollIntervalMs = null,
    ): ProviderPermit {
        $waitBudgetMs = max(0, $maxWaitMs ?? (int) config('face_recognition.search.capacity_wait_ms', 1200));
        $stepMs = max(20, $pollIntervalMs ?? (int) config('face_recognition.search.capacity_poll_interval_ms', 60));
        $deadlineNs = hrtime(true) + ($waitBudgetMs * 1_000_000);

        while (true) {
            try {
                return $this->acquirePermit(
                    provider: $provider,
                    providerAccountNamespace: $providerAccountNamespace,
                    pool: $pool,
                    agencyId: $agencyId,
                    workIntentId: $workIntentId,
                    leaseTtlSeconds: $leaseTtlSeconds,
                );
            } catch (FaceProviderException $e) {
                if ($e->category !== 'rate_limited' || $e->providerErrorCode !== 'provider_concurrency_pool_busy') {
                    throw $e;
                }
                if (hrtime(true) >= $deadlineNs) {
                    throw $e;
                }
                usleep($stepMs * 1000);
            }
        }
    }

    public function releasePermit(ProviderPermit $permit): void
    {
        FaceProviderConcurrencyLease::query()
            ->where('id', $permit->leaseId)
            ->where('owner_token', $permit->ownerToken)
            ->update([
                'owner_token' => null,
                'agency_id' => null,
                'work_intent_id' => null,
                'leased_until' => null,
                'updated_at' => now(),
            ]);
    }

    public function consumeRequestRateSlot(string $provider, string $providerAccountNamespace): void
    {
        $this->enforcePerKeyRateLimit($provider, $providerAccountNamespace, true);
    }

    public function activeLeaseCount(string $provider, string $providerAccountNamespace, string $pool): int
    {
        return FaceProviderConcurrencyLease::query()
            ->where('provider', $provider)
            ->where('provider_account_namespace', $providerAccountNamespace)
            ->where('pool', $pool)
            ->whereNotNull('owner_token')
            ->where('leased_until', '>', now())
            ->count();
    }

    private function poolLimit(string $pool): int
    {
        $maxTotal = max(1, (int) config('face_recognition.concurrency.provider_max_in_flight', 10));
        $indexing = max(1, (int) config('face_recognition.concurrency.indexing_slots', 2));
        $search = max(1, (int) config('face_recognition.concurrency.search_slots', 6));
        $headroom = max(0, (int) config('face_recognition.concurrency.headroom_slots', 2));

        if (($indexing + $search + $headroom) > $maxTotal) {
            throw new InvalidArgumentException('Configured concurrency allocation exceeds SightRadar account-wide in-flight limit.');
        }

        $resolved = match ($pool) {
            'indexing' => $indexing,
            'search' => $search,
            'headroom' => $headroom,
            default => throw new InvalidArgumentException(sprintf('Unknown concurrency pool [%s].', $pool)),
        };

        if ($resolved < 1) {
            throw new InvalidArgumentException(sprintf('Concurrency pool [%s] requires at least 1 configured slot.', $pool));
        }

        return $resolved;
    }

    private function enforcePerKeyRateLimit(string $provider, string $providerAccountNamespace, bool $consume = true): void
    {
        if (app()->environment('production')) {
            $store = Cache::getStore();
            if ($store instanceof ArrayStore || $store instanceof FileStore || $store instanceof NullStore) {
                throw FaceProviderException::upstream('Shared distributed cache store (Redis) is required for production provider rate limiting.', 503);
            }
        }

        $maxRps = max(1, (int) config('face_recognition.concurrency.max_rps_per_key', 50));
        $bucket = sprintf('pixera:face:rps:%s:%s:%d', $provider, $providerAccountNamespace, time());

        if (! $consume) {
            if ((int) Cache::get($bucket, 0) >= $maxRps) {
                throw FaceProviderException::rateLimited('provider_rps_limit_exceeded');
            }

            return;
        }

        Cache::add($bucket, 0, 5);
        $count = (int) Cache::increment($bucket);
        if ($count > $maxRps) {
            throw FaceProviderException::rateLimited('provider_rps_limit_exceeded');
        }
    }
}
