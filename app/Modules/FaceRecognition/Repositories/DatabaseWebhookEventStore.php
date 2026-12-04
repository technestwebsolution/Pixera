<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Repositories;

use App\Modules\FaceRecognition\Contracts\WebhookEventStore;
use App\Modules\FaceRecognition\DTOs\WebhookDeliveryRecord;
use App\Modules\FaceRecognition\Models\FaceWebhookEvent;
use Illuminate\Database\QueryException;
use InvalidArgumentException;

final class DatabaseWebhookEventStore implements WebhookEventStore
{
    public const int DEFAULT_STALE_CLAIM_SECONDS = 300;

    public function recordIfNew(WebhookDeliveryRecord $record): bool
    {
        return $this->claimOrRecover($record, self::DEFAULT_STALE_CLAIM_SECONDS);
    }

    public function claimOrRecover(WebhookDeliveryRecord $record, int $staleAfterSeconds = self::DEFAULT_STALE_CLAIM_SECONDS): bool
    {
        $now = now();

        try {
            FaceWebhookEvent::query()->create([
                'provider' => $record->provider,
                'provider_account_namespace' => $record->providerAccountNamespace,
                'idempotency_key' => $record->idempotencyKey,
                'event_type' => $record->eventType,
                'payload_digest' => $record->payloadDigest,
                'status' => $record->status,
                'attempts' => 1,
                'claimed_at' => $now,
            ]);

            return true;
        } catch (QueryException) {
            $staleCutoff = $now->copy()->subSeconds(max(1, $staleAfterSeconds));

            $reclaimed = FaceWebhookEvent::query()
                ->where('provider', $record->provider)
                ->where('provider_account_namespace', $record->providerAccountNamespace)
                ->where('idempotency_key', $record->idempotencyKey)
                ->where(function ($query) use ($staleCutoff): void {
                    $query->where('status', 'failed')
                        ->orWhere(function ($staleQuery) use ($staleCutoff): void {
                            $staleQuery->where('status', 'received')
                                ->where('claimed_at', '<=', $staleCutoff);
                        });
                })
                ->update([
                    'status' => 'received',
                    'claimed_at' => $now,
                    'last_error_code' => null,
                    'attempts' => FaceWebhookEvent::query()->getConnection()->raw('attempts + 1'),
                    'updated_at' => $now,
                ]);

            return $reclaimed === 1;
        }
    }

    public function markStatus(string $provider, string $providerAccountNamespace, string $idempotencyKey, string $status): void
    {
        if (! in_array($status, ['received', 'processed', 'ignored', 'failed'], true)) {
            throw new InvalidArgumentException('Unsupported webhook delivery processing status.');
        }

        $now = now();

        FaceWebhookEvent::query()
            ->where('provider', $provider)
            ->where('provider_account_namespace', $providerAccountNamespace)
            ->where('idempotency_key', $idempotencyKey)
            ->update([
                'status' => $status,
                'processed_at' => in_array($status, ['processed', 'ignored'], true) ? $now : null,
                'updated_at' => $now,
            ]);
    }

    public function markFailed(
        string $provider,
        string $providerAccountNamespace,
        string $idempotencyKey,
        string $errorCode,
    ): void {
        FaceWebhookEvent::query()
            ->where('provider', $provider)
            ->where('provider_account_namespace', $providerAccountNamespace)
            ->where('idempotency_key', $idempotencyKey)
            ->update([
                'status' => 'failed',
                'last_error_code' => substr($errorCode, 0, 64),
                'updated_at' => now(),
            ]);
    }

    public function find(string $provider, string $providerAccountNamespace, string $idempotencyKey): ?WebhookDeliveryRecord
    {
        $row = FaceWebhookEvent::query()
            ->where('provider', $provider)
            ->where('provider_account_namespace', $providerAccountNamespace)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($row === null) {
            return null;
        }

        return new WebhookDeliveryRecord(
            provider: (string) $row->provider,
            providerAccountNamespace: (string) $row->provider_account_namespace,
            idempotencyKey: (string) $row->idempotency_key,
            eventType: (string) $row->event_type,
            payloadDigest: (string) $row->payload_digest,
            status: (string) $row->status,
        );
    }
}
