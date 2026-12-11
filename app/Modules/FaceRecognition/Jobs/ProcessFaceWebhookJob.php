<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Jobs;

use App\Modules\FaceRecognition\Contracts\BiometricDeletionRepository;
use App\Modules\FaceRecognition\Contracts\WebhookEventStore;
use App\Modules\FaceRecognition\Enums\DeletionPhase;
use App\Modules\FaceRecognition\Models\BiometricDeletionRecord;
use App\Modules\FaceRecognition\Models\FaceCollection;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantResourceRoutes;
use App\Modules\MediaAndGalleries\Jobs\Middleware\UseMediaTenant;
use App\Modules\MediaAndGalleries\Support\MediaDatabase;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Processes verified SightRadar webhook deliveries cleanly inside idempotent WebhookEventStore boundaries.
 */
final class ProcessFaceWebhookJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public ?string $tenantAgency = null;

    public int $tenantGeneration = 1;

    /** @return list<object> */
    public function middleware(): array
    {
        return $this->tenantAgency === null ? [] : [new UseMediaTenant($this->tenantAgency, $this->tenantGeneration)];
    }

    public int $tries = 3;

    public int $timeout = 60;

    /** @param  array<string, mixed>  $payload */
    public function __construct(
        public readonly string $namespace,
        public readonly string $idempotencyKey,
        public readonly string $eventType,
        public readonly array $payload,
    ) {
        if (MediaDatabase::tenantEnabled() && $this->eventType === 'collection.deletion.completed') {
            $key = 'sightradar|'.$this->namespace.'|'.trim((string) ($this->payload['collection_id'] ?? ''));
            $route = app(TenantResourceRoutes::class)->resolve('face_collection', $key);
            $this->tenantAgency = $route?->agency_id;
            $this->tenantGeneration = (int) ($route?->generation ?? 1);
        }
    }

    public function handle(
        WebhookEventStore $store,
        BiometricDeletionRepository $deletions,
    ): void {
        if (config('face_recognition.enabled') !== true) {
            return;
        }

        if (MediaDatabase::tenantEnabled() && $this->tenantAgency === null) {
            $store->markStatus('sightradar', $this->namespace, $this->idempotencyKey, 'ignored');

            return;
        }

        try {
            if ($this->eventType === 'collection.deletion.completed') {
                $externalCollectionId = is_string($this->payload['collection_id'] ?? null)
                    ? trim((string) $this->payload['collection_id'])
                    : '';

                if ($externalCollectionId !== '') {
                    $collection = FaceCollection::query()
                        ->where('provider', 'sightradar')
                        ->where('provider_account_namespace', $this->namespace)
                        ->where('external_collection_id', $externalCollectionId)
                        ->first();

                    if ($collection !== null) {
                        $collection->forceFill([
                            'status' => 'deleted',
                            'deletion_phase' => DeletionPhase::Completed->value,
                            'indexed_photo_count' => 0,
                            'last_verified_zero_at' => now(),
                        ])->save();

                        $deletion = BiometricDeletionRecord::query()
                            ->where('agency_id', $collection->agency_id)
                            ->where('collection_id', $collection->id)
                            ->whereIn('phase', [DeletionPhase::DeletionPending->value, DeletionPhase::Deleting->value])
                            ->latest('requested_at')
                            ->first();

                        if ($deletion !== null) {
                            $deletions->markVerifiedZero(
                                (string) $collection->agency_id,
                                (string) $deletion->id,
                                is_string($this->payload['workflow_id'] ?? null) ? (string) $this->payload['workflow_id'] : null,
                            );
                        }
                    }
                }

                $store->markStatus('sightradar', $this->namespace, $this->idempotencyKey, 'processed');

                return;
            }

            // Documented non-actionable or disabled batch event types stay durably ignored without retrying.
            $store->markStatus('sightradar', $this->namespace, $this->idempotencyKey, 'ignored');
        } catch (Throwable $e) {
            $store->markStatus('sightradar', $this->namespace, $this->idempotencyKey, 'failed');
            throw $e;
        }
    }
}
