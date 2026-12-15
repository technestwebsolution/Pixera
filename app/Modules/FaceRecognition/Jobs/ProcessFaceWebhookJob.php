<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Jobs;

use App\Modules\FaceRecognition\Contracts\BiometricDeletionRepository;
use App\Modules\FaceRecognition\Contracts\WebhookEventStore;
use App\Modules\FaceRecognition\Enums\DeletionPhase;
use App\Modules\FaceRecognition\Models\BiometricDeletionRecord;
use App\Modules\FaceRecognition\Models\FaceCollection;
use App\Modules\FaceRecognition\Services\FaceCollectionManager;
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
            $this->tenantGeneration = (int) ($route->generation ?? 1);
        }
    }

    public function handle(
        WebhookEventStore $store,
        BiometricDeletionRepository $deletions,
    ): void {
        try {
            $verified = $this->eventType === 'collection.deletion.completed'
                && config('face_recognition.enabled') === true
                && config('face_recognition.webhook_enabled') === true
                && $this->namespace === config('face_recognition.indexing.account_namespace')
                && (! MediaDatabase::tenantEnabled() || $this->tenantAgency !== null)
                && $this->verifyDeletion($deletions);

            $store->markStatus('sightradar', $this->namespace, $this->idempotencyKey, $verified ? 'processed' : 'ignored');
        } catch (Throwable $e) {
            $store->markStatus('sightradar', $this->namespace, $this->idempotencyKey, 'failed');
            throw $e;
        }
    }

    private function verifyDeletion(BiometricDeletionRepository $deletions): bool
    {
        $externalId = $this->payload['collection_id'] ?? null;
        $workflow = $this->payload['workflow_id'] ?? null;
        if (! is_string($externalId) || trim($externalId) === ''
            || (array_key_exists('workflow_id', $this->payload) && (! is_string($workflow) || trim($workflow) === ''))) {
            return false;
        }

        $collections = FaceCollection::query()
            ->where('provider', 'sightradar')
            ->where('provider_account_namespace', $this->namespace)
            ->where('external_collection_id', $externalId)
            ->when($this->tenantAgency, fn ($query) => $query->where('agency_id', $this->tenantAgency))
            ->whereNotNull('provider_verified_at')
            ->where('status', 'deleting')->where('deletion_phase', DeletionPhase::Deleting->value)
            ->limit(2)->get();
        if ($collections->count() !== 1) {
            return false;
        }

        $collection = $collections->firstOrFail();
        $record = BiometricDeletionRecord::query()
            ->where('agency_id', $collection->agency_id)->where('gallery_id', $collection->gallery_id)
            ->where('collection_id', $collection->id)->where('fenced_index_generation', $collection->index_generation)
            ->where('scope', 'collection_erasure')->where('verified_zero', false)
            ->whereIn('phase', [DeletionPhase::DeletionPending->value, DeletionPhase::Deleting->value])
            ->first();
        if ($record === null || ($workflow !== null && $record->external_workflow_id !== null && $workflow !== $record->external_workflow_id)) {
            return false;
        }

        // A signed delivery triggers a status read only. It cannot authorize DELETE or prove erasure.
        $status = app(FaceCollectionManager::class)->collectionDeletionStatusWithHeadroom($collection);
        if ($status->phase !== DeletionPhase::Completed || ! $status->verifiedZero
            || $status->providerCollectionId !== $externalId
            || ($workflow !== null && $workflow !== $status->workflowId)
            || ($record->external_workflow_id !== null && $record->external_workflow_id !== $status->workflowId)) {
            return false;
        }

        $deletions->markVerifiedZero($collection->agency_id, $record->id, $status);

        return true;
    }
}
