<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Contracts;

use App\Modules\FaceRecognition\DTOs\WebhookDeliveryRecord;

/**
 * Durable webhook replay deduplication and status-tracking boundary;
 * live webhook endpoints remain disabled until later phase approval.
 */
interface WebhookEventStore
{
    public function recordIfNew(WebhookDeliveryRecord $record): bool;

    public function markStatus(string $provider, string $providerAccountNamespace, string $idempotencyKey, string $status): void;

    public function find(string $provider, string $providerAccountNamespace, string $idempotencyKey): ?WebhookDeliveryRecord;
}
