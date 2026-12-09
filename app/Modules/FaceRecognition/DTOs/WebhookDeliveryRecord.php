<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\DTOs;

use InvalidArgumentException;

final readonly class WebhookDeliveryRecord
{
    public function __construct(
        public string $provider,
        public string $providerAccountNamespace,
        public string $idempotencyKey,
        public string $eventType,
        public string $payloadDigest,
        public string $status,
    ) {
        foreach ([$provider, $providerAccountNamespace, $idempotencyKey, $eventType, $payloadDigest, $status] as $field) {
            if (trim($field) === '') {
                throw new InvalidArgumentException('Webhook delivery record fields cannot be empty.');
            }
        }
        if (! in_array($status, ['received', 'processed', 'ignored', 'failed'], true)) {
            throw new InvalidArgumentException('Unsupported webhook delivery processing status.');
        }
    }
}
