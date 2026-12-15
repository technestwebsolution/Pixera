<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Jobs;

use App\Modules\FaceRecognition\Services\FaceIndexingService;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantContext;
use App\Modules\MediaAndGalleries\Jobs\Middleware\UseMediaTenant;
use App\Modules\MediaAndGalleries\Repositories\EloquentStorageConnectionRepository;
use App\Modules\MediaAndGalleries\Support\MediaDatabase;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Consumes `face_index_remove` intents to invalidate obsolete asset versions or excluded/unavailable photos
 * and trigger photo-level biometric removal in M06 without touching original Drive files.
 */
final class ProcessFaceRemovalIntentJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tenantGeneration = 1;

    /** @return list<object> */
    public function middleware(): array
    {
        return [new UseMediaTenant($this->agencyId, $this->tenantGeneration)];
    }

    public int $tries = 5;

    public int $timeout = 90;

    public function __construct(
        public readonly string $agencyId,
        public readonly string $workIntentId,
    ) {
        if (MediaDatabase::tenantEnabled()) {
            $context = app(TenantContext::class);
            abort_unless($context->agency() === $this->agencyId, 409);
            $this->tenantGeneration = $context->generation();
        }
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [15, 45, 105, 240];
    }

    public function handle(
        EloquentStorageConnectionRepository $connections,
        FaceIndexingService $indexingService,
    ): void {
        if (config('face_recognition.enabled') !== true) {
            return;
        }

        $workerId = 'job:face-remove:'.gethostname().':'.getmypid();
        $claimed = $connections->claimSpecificWorkIntent(
            $this->workIntentId,
            $workerId,
            max(30, (int) config('face_recognition.concurrency.lease_ttl_seconds', 90)),
        );

        if ($claimed === null) {
            return;
        }

        $claimNonce = (string) $claimed->claim_token;
        $claimGen = (int) $claimed->claim_generation;
        $payload = is_array($claimed->payload) ? $claimed->payload : [];

        if ($claimed->agency_id !== $this->agencyId || $claimed->intent_type !== 'face_index_remove') {
            $connections->failWorkIntentFenced((string) $claimed->agency_id, (string) $claimed->id, $claimNonce, $claimGen, 'intent_scope_mismatch');

            return;
        }

        $galleryId = (string) ($payload['gallery_id'] ?? '');
        $assetId = (string) ($payload['asset_id'] ?? $claimed->target_id ?? '');
        $assetVersion = (int) ($payload['asset_version'] ?? $claimed->asset_version ?? 0);
        $reason = (string) ($payload['reason'] ?? 'asset_removed');
        $markExcluded = str_contains($reason, 'excluded') || str_contains($reason, 'erasure');

        if ($galleryId === '' || $assetId === '' || $assetVersion <= 0
            || ($payload['agency_id'] ?? null) !== $this->agencyId
            || $assetId !== $claimed->target_id || $assetVersion !== $claimed->asset_version) {
            $connections->failWorkIntentFenced($this->agencyId, (string) $claimed->id, $claimNonce, $claimGen, 'malformed_face_remove_intent');

            return;
        }

        try {
            $completed = $indexingService->removeObsoleteOrExcludedAssetVersion(
                agencyId: $this->agencyId,
                galleryId: $galleryId,
                assetId: $assetId,
                assetVersion: $assetVersion,
                reason: $reason,
                markExcluded: $markExcluded,
            );

            if ($completed) {
                $connections->completeWorkIntentFenced($this->agencyId, (string) $claimed->id, $claimNonce, $claimGen);

                return;
            }

            $delay = 25 + random_int(1, 15);
            $connections->releaseWorkIntentWithBackoffFenced($this->agencyId, (string) $claimed->id, $claimNonce, $claimGen, $delay, 'remote_delete_pending_retry');
            $this->release($delay);
        } catch (Throwable $e) {
            $connections->releaseWorkIntentWithBackoffFenced($this->agencyId, (string) $claimed->id, $claimNonce, $claimGen, 45, 'face_remove_unexpected_error');
            throw $e;
        }
    }
}
