<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Jobs;

use App\Modules\FaceRecognition\Contracts\BiometricDeletionRepository;
use App\Modules\FaceRecognition\Contracts\WebhookEventStore;
use App\Modules\FaceRecognition\Enums\DeletionPhase;
use App\Modules\FaceRecognition\Models\BiometricDeletionRecord;
use App\Modules\FaceRecognition\Models\FaceCollection;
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

    public int $tries = 3;

    public int $timeout = 60;

    /** @param  array<string, mixed>  $payload */
    public function __construct(
        public readonly string $namespace,
        public readonly string $idempotencyKey,
        public readonly string $eventType,
        public readonly array $payload,
    ) {}

    public function handle(
        WebhookEventStore $store,
        BiometricDeletionRepository $deletions,
    ): void {
        if (config('face_recognition.enabled') !== true) {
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
