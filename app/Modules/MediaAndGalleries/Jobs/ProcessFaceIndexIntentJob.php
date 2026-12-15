<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Jobs;

use App\Modules\FaceRecognition\Contracts\BiometricExclusionPolicy;
use App\Modules\FaceRecognition\Services\BiometricApprovalPolicy;
use App\Modules\FaceRecognition\Services\FaceIndexingService;
use App\Modules\IdentityAndOrganizations\Models\Agency;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantContext;
use App\Modules\MediaAndGalleries\Exceptions\MediaAccessException;
use App\Modules\MediaAndGalleries\Exceptions\MediaStorageAuthorizationException;
use App\Modules\MediaAndGalleries\Exceptions\MediaStorageProviderException;
use App\Modules\MediaAndGalleries\Jobs\Middleware\UseMediaTenant;
use App\Modules\MediaAndGalleries\Models\AgencyStorageConnection;
use App\Modules\MediaAndGalleries\Models\Gallery;
use App\Modules\MediaAndGalleries\Models\GalleryAsset;
use App\Modules\MediaAndGalleries\Models\StorageSyncWorkIntent;
use App\Modules\MediaAndGalleries\Repositories\EloquentStorageConnectionRepository;
use App\Modules\MediaAndGalleries\Services\FaceImagePreparationService;
use App\Modules\MediaAndGalleries\Support\MediaDatabase;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Consumes durable `face_index_prepare` work intents from M07, validates full tenant/gallery/asset/connection
 * and biometric authorization gates, prepares a private recognition JPEG, and delegates indexing to M06.
 */
final class ProcessFaceIndexIntentJob implements ShouldQueue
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
        BiometricExclusionPolicy $exclusionPolicy,
        FaceImagePreparationService $imagePreparer,
        FaceIndexingService $indexingService,
    ): void {
        if (config('face_recognition.enabled') !== true) {
            return;
        }

        $queuedIntent = StorageSyncWorkIntent::query()
            ->where('agency_id', $this->agencyId)
            ->where('id', $this->workIntentId)
            ->where('intent_type', 'face_index_prepare')
            ->first();
        $queuedPayload = is_array($queuedIntent?->payload) ? $queuedIntent->payload : [];
        $queuedGalleryId = (string) ($queuedPayload['gallery_id'] ?? '');

        if ($queuedGalleryId !== '' && ! app(BiometricApprovalPolicy::class)->canDispatchForGallery($this->agencyId, $queuedGalleryId)) {
            return;
        }

        $workerId = 'job:face-index:'.gethostname().':'.getmypid();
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

        if ($claimed->agency_id !== $this->agencyId || $claimed->intent_type !== 'face_index_prepare') {
            $connections->failWorkIntentFenced((string) $claimed->agency_id, (string) $claimed->id, $claimNonce, $claimGen, 'intent_scope_mismatch');

            return;
        }

        $galleryId = (string) ($payload['gallery_id'] ?? '');
        $assetId = (string) ($payload['asset_id'] ?? $claimed->target_id ?? '');
        $assetVersion = (int) ($payload['asset_version'] ?? $claimed->asset_version ?? 0);
        $expectedConnGen = (int) ($payload['connection_generation'] ?? $claimed->connection_generation ?? 0);
        $expectedGalleryGen = (int) ($payload['gallery_lifecycle_generation'] ?? $claimed->gallery_lifecycle_generation ?? 0);
        $operationId = (string) ($payload['operation_id'] ?? hash('sha256', $this->agencyId.'|'.$galleryId.'|'.$assetId.'|v'.$assetVersion));

        if ($galleryId === '' || $assetId === '' || $assetVersion <= 0) {
            $connections->failWorkIntentFenced($this->agencyId, (string) $claimed->id, $claimNonce, $claimGen, 'malformed_face_intent');

            return;
        }

        $agencyActive = Agency::query()
            ->where('id', $this->agencyId)
            ->where('status', 'active')
            ->exists();

        if (! $agencyActive) {
            $connections->failWorkIntentFenced($this->agencyId, (string) $claimed->id, $claimNonce, $claimGen, 'agency_inactive');

            return;
        }

        $gallery = Gallery::query()
            ->where('agency_id', $this->agencyId)
            ->where('id', $galleryId)
            ->first();

        if ($gallery === null
            || $gallery->status !== 'published'
            || ! $gallery->face_recognition_enabled
            || ! $gallery->biometric_indexing_authorized
            || $gallery->face_indexing_paused) {
            $reason = $gallery?->face_indexing_paused ? 'gallery_indexing_paused' : 'gallery_biometric_unauthorized';
            $connections->failWorkIntentFenced($this->agencyId, (string) $claimed->id, $claimNonce, $claimGen, $reason);

            return;
        }

        if ($expectedGalleryGen > 0 && (int) $gallery->lifecycle_generation !== $expectedGalleryGen) {
            $connections->failWorkIntentFenced($this->agencyId, (string) $claimed->id, $claimNonce, $claimGen, 'gallery_generation_superseded');

            return;
        }

        $connection = AgencyStorageConnection::query()
            ->where('agency_id', $this->agencyId)
            ->where('id', $claimed->storage_connection_id)
            ->where('status', 'active')
            ->first();

        if ($connection === null || ($expectedConnGen > 0 && (int) $connection->lifecycle_generation !== $expectedConnGen)) {
            $connections->failWorkIntentFenced($this->agencyId, (string) $claimed->id, $claimNonce, $claimGen, 'connection_superseded');

            return;
        }

        $asset = GalleryAsset::query()
            ->where('agency_id', $this->agencyId)
            ->where('gallery_id', $galleryId)
            ->where('id', $assetId)
            ->first();

        if ($asset === null
            || $asset->publication_status !== 'published'
            || (int) $asset->current_version !== $assetVersion
            || (bool) $asset->biometric_excluded) {
            $connections->failWorkIntentFenced($this->agencyId, (string) $claimed->id, $claimNonce, $claimGen, 'asset_ineligible_or_superseded');

            return;
        }

        if ($exclusionPolicy->isAssetExcludedFromIndexing($this->agencyId, $galleryId, $assetId, $assetVersion)) {
            $connections->completeWorkIntentFenced($this->agencyId, (string) $claimed->id, $claimNonce, $claimGen);

            return;
        }

        $prepared = null;

        try {
            $prepared = $imagePreparer->prepareForAsset(
                agencyId: $this->agencyId,
                galleryId: $galleryId,
                assetId: $assetId,
                expectedAssetVersion: $assetVersion,
                expectedConnectionGeneration: $expectedConnGen > 0 ? $expectedConnGen : (int) $connection->lifecycle_generation,
            );

            $outcome = $indexingService->indexPreparedAsset(
                agencyId: $this->agencyId,
                galleryId: $galleryId,
                assetId: $assetId,
                assetVersion: $assetVersion,
                operationId: $operationId,
                preparedImage: $prepared,
                galleryIndexLimit: $gallery->face_index_limit,
                workIntentId: (string) $claimed->id,
                workerIdentifier: $workerId,
            );

            if ($outcome->walletExhausted) {
                $gallery->forceFill([
                    'face_indexing_paused' => true,
                    'face_indexing_paused_reason' => 'wallet_exhausted',
                    'face_indexing_paused_at' => now(),
                ])->save();
                $connections->failWorkIntentFenced($this->agencyId, (string) $claimed->id, $claimNonce, $claimGen, 'wallet_exhausted');

                return;
            }

            if ($outcome->reconciliationRequired) {
                $connections->failWorkIntentFenced(
                    $this->agencyId,
                    (string) $claimed->id,
                    $claimNonce,
                    $claimGen,
                    $outcome->errorCode ?? 'reconciliation_required',
                );

                return;
            }

            if ($outcome->retryable) {
                $maxAttempts = max(1, (int) config('face_recognition.indexing.max_attempts', 5));
                if ((int) $claimed->attempts >= $maxAttempts) {
                    $connections->failWorkIntentFenced($this->agencyId, (string) $claimed->id, $claimNonce, $claimGen, $outcome->errorCode ?? 'max_attempts_exceeded');

                    return;
                }

                $delay = $this->jitteredBackoff((int) $claimed->attempts);
                $connections->releaseWorkIntentWithBackoffFenced($this->agencyId, (string) $claimed->id, $claimNonce, $claimGen, $delay, $outcome->errorCode ?? 'provider_retryable');
                $this->release($delay);

                return;
            }

            if ($outcome->status === 'failed') {
                $connections->failWorkIntentFenced($this->agencyId, (string) $claimed->id, $claimNonce, $claimGen, $outcome->errorCode ?? 'indexing_failed');

                return;
            }

            $connections->completeWorkIntentFenced($this->agencyId, (string) $claimed->id, $claimNonce, $claimGen);
        } catch (MediaStorageAuthorizationException $e) {
            $connections->failWorkIntentFenced($this->agencyId, (string) $claimed->id, $claimNonce, $claimGen, $e->errorCode);
        } catch (MediaAccessException) {
            $connections->failWorkIntentFenced($this->agencyId, (string) $claimed->id, $claimNonce, $claimGen, 'image_preparation_invalid');
        } catch (MediaStorageProviderException $e) {
            $maxAttempts = max(1, (int) config('face_recognition.indexing.max_attempts', 5));
            if ($e->retryable && (int) $claimed->attempts < $maxAttempts) {
                $delay = $this->jitteredBackoff((int) $claimed->attempts);
                $connections->releaseWorkIntentWithBackoffFenced($this->agencyId, (string) $claimed->id, $claimNonce, $claimGen, $delay, $e->errorCode);
                $this->release($delay);

                return;
            }
            $connections->failWorkIntentFenced($this->agencyId, (string) $claimed->id, $claimNonce, $claimGen, $e->errorCode);
        } catch (Throwable $e) {
            $connections->releaseWorkIntentWithBackoffFenced($this->agencyId, (string) $claimed->id, $claimNonce, $claimGen, 45, 'face_index_unexpected_error');
            throw $e;
        } finally {
            $imagePreparer->cleanupPreparedImage($prepared);
        }
    }

    private function jitteredBackoff(int $attempts): int
    {
        $base = max(5, (int) config('face_recognition.indexing.base_backoff_seconds', 15));
        $max = max($base, (int) config('face_recognition.indexing.max_backoff_seconds', 300));
        $computed = min($max, $base * (2 ** max(0, min(5, $attempts - 1))));

        return $computed + random_int(1, 15);
    }
}
