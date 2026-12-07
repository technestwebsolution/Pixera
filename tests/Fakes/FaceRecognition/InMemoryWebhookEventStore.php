<?php

declare(strict_types=1);

namespace Tests\Fakes\FaceRecognition;

use App\Modules\FaceRecognition\Contracts\WebhookEventStore;
use App\Modules\FaceRecognition\DTOs\WebhookDeliveryRecord;

final class InMemoryWebhookEventStore implements WebhookEventStore
{
    /** @var array<string, WebhookDeliveryRecord> */
    private array $events = [];

    public function recordIfNew(WebhookDeliveryRecord $record): bool
    {
        $key = $this->key($record->provider, $record->providerAccountNamespace, $record->idempotencyKey);
        if (isset($this->events[$key])) {
            return false;
        }
        $this->events[$key] = $record;

        return true;
    }

    public function markStatus(string $provider, string $providerAccountNamespace, string $idempotencyKey, string $status): void
    {
        $key = $this->key($provider, $providerAccountNamespace, $idempotencyKey);
        if (! isset($this->events[$key])) {
            return;
        }
        $existing = $this->events[$key];
        $this->events[$key] = new WebhookDeliveryRecord(
            provider: $existing->provider,
            providerAccountNamespace: $existing->providerAccountNamespace,
            idempotencyKey: $existing->idempotencyKey,
            eventType: $existing->eventType,
            payloadDigest: $existing->payloadDigest,
            status: $status,
        );
    }

    public function find(string $provider, string $providerAccountNamespace, string $idempotencyKey): ?WebhookDeliveryRecord
    {
        return $this->events[$this->key($provider, $providerAccountNamespace, $idempotencyKey)] ?? null;
    }

    private function key(string $provider, string $namespace, string $idempotencyKey): string
    {
        return $provider.'|'.$namespace.'|'.$idempotencyKey;
    }
}
