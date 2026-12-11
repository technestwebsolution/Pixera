<?php

declare(strict_types=1);

namespace App\Modules\MediaAndGalleries\Jobs;

use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantContext;
use App\Modules\MediaAndGalleries\Exceptions\MediaAccessException;
use App\Modules\MediaAndGalleries\Exceptions\MediaStorageAuthorizationException;
use App\Modules\MediaAndGalleries\Exceptions\MediaStorageProviderException;
use App\Modules\MediaAndGalleries\Jobs\Middleware\UseMediaTenant;
use App\Modules\MediaAndGalleries\Models\GalleryAsset;
use App\Modules\MediaAndGalleries\Repositories\EloquentStorageConnectionRepository;
use App\Modules\MediaAndGalleries\Services\PrivateThumbnailService;
use App\Modules\MediaAndGalleries\Support\MediaDatabase;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class GenerateAssetThumbnailsJob implements ShouldQueue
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

    public int $tries = 4;

    public int $timeout = 90;

    public function __construct(
        public readonly string $agencyId,
        public readonly string $galleryId,
        public readonly string $assetId,
        public readonly int $assetVersion,
        public readonly string $variant = 'thumb_sm',
        public readonly ?string $workIntentId = null,
    ) {
        if (MediaDatabase::tenantEnabled()) {
            $context = app(TenantContext::class);
            abort_unless($context->agency() === $this->agencyId, 409);
            $this->tenantGeneration = $context->generation();
        }
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 30, 90];
    }

    public function handle(
        PrivateThumbnailService $thumbnails,
        EloquentStorageConnectionRepository $connections,
    ): void {
        if (config('media.google_drive.enabled') !== true && config('media.local_uploads.enabled') !== true) {
            return;
        }

        $claimed = null;
        $claimNonce = '';
        $claimGen = 0;

        if ($this->workIntentId !== null) {
            $claimed = $connections->claimSpecificWorkIntent(
                $this->workIntentId,
                'job:thumb:'.gethostname().':'.getmypid(),
                max(30, (int) config('media.sync.stale_claim_ttl_seconds', 300)),
            );
            if ($claimed === null) {
                return;
            }

            $claimNonce = (string) $claimed->claim_token;
            $claimGen = (int) $claimed->claim_generation;

            if ($claimed->agency_id !== $this->agencyId
                || ($claimed->target_id !== null && $claimed->target_id !== $this->assetId)
                || ($claimed->asset_version !== null && (int) $claimed->asset_version !== $this->assetVersion)) {
                $connections->failWorkIntentFenced((string) $claimed->agency_id, (string) $claimed->id, $claimNonce, $claimGen, 'intent_scope_mismatch');

                return;
            }
        }

        try {
            $thumbnails->getOrGenerateVariant(
                agencyId: $this->agencyId,
                galleryId: $this->galleryId,
                assetId: $this->assetId,
                expectedVersion: $this->assetVersion,
                variantName: $this->variant,
            );

            if ($claimed !== null) {
                $connections->completeWorkIntentFenced($this->agencyId, (string) $claimed->id, $claimNonce, $claimGen);
            }
        } catch (MediaAccessException $e) {
            if ($claimed !== null) {
                $connections->failWorkIntentFenced($this->agencyId, (string) $claimed->id, $claimNonce, $claimGen, 'thumbnail_source_invalid');
            }
            $this->fail($e);
        } catch (MediaStorageAuthorizationException $e) {
            if ($e->errorCode === 'drive_forbidden') {
                $asset = GalleryAsset::query()
                    ->where('agency_id', $this->agencyId)
                    ->where('gallery_id', $this->galleryId)
                    ->where('id', $this->assetId)
                    ->first();
                if ($asset !== null) {
                    $intentional = in_array((string) $asset->publication_status, ['draft', 'published', 'hidden'], true)
                        ? (string) $asset->publication_status
                        : $asset->last_intentional_publication_status;
                    $asset->forceFill([
                        'last_intentional_publication_status' => $intentional,
                        'publication_status' => 'unavailable',
                    ])->save();
                }
            }
            if ($claimed !== null) {
                $connections->failWorkIntentFenced($this->agencyId, (string) $claimed->id, $claimNonce, $claimGen, $e->errorCode);
            }
            $this->fail($e);
        } catch (MediaStorageProviderException $e) {
            if ($claimed !== null && $e->retryable) {
                $connections->releaseWorkIntentWithBackoffFenced($this->agencyId, (string) $claimed->id, $claimNonce, $claimGen, 25 + random_int(1, 20), $e->errorCode);
                $this->release(25);

                return;
            }
            if ($claimed !== null) {
                $connections->failWorkIntentFenced($this->agencyId, (string) $claimed->id, $claimNonce, $claimGen, $e->errorCode);
            }
            $this->fail($e);
        }
    }
}
