<?php

declare(strict_types=1);

namespace App\Modules\FaceRecognition\Http\Controllers;

use App\Modules\FaceRecognition\Contracts\WebhookEventStore;
use App\Modules\FaceRecognition\DTOs\WebhookDeliveryRecord;
use App\Modules\FaceRecognition\Jobs\ProcessFaceWebhookJob;
use App\Modules\FaceRecognition\Services\Providers\SightRadarWebhookVerifier;
use App\Modules\MediaAndGalleries\Support\QueueRouting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Receives signed SightRadar lifecycle webhooks (e.g. collection.deletion.completed).
 * Remains disabled while FACE_RECOGNITION_ENABLED or FACE_RECOGNITION_WEBHOOK_ENABLED is false;
 * synchronous photo indexing never expects or waits on webhook completion events.
 */
final class SightRadarWebhookController
{
    public function receive(
        Request $request,
        SightRadarWebhookVerifier $verifier,
        WebhookEventStore $store,
    ): JsonResponse {
        if (config('face_recognition.enabled') !== true || config('face_recognition.webhook_enabled') !== true) {
            return response()->json(['message' => 'Face recognition webhook receiver is disabled.'], 503);
        }

        $secret = trim((string) config('services.sightradar.webhook_secret', ''));
        if ($secret === '') {
            return response()->json(['message' => 'Webhook signing configuration is missing.'], 503);
        }

        $rawBody = $request->getContent();
        $timestamp = trim((string) $request->header('X-SightRadar-Timestamp', ''));
        $signature = trim((string) $request->header('X-SightRadar-Signature', ''));
        $maxSkew = max(30, (int) config('face_recognition.sightradar.webhook_max_skew_seconds', 300));

        if (! $verifier->verify($rawBody, $timestamp, $signature, $secret, maxSkewSeconds: $maxSkew)) {
            return response()->json(['message' => 'Invalid AI provider notification signature.'], 401);
        }

        $payload = json_decode($rawBody, true);
        if (! is_array($payload) || ! isset($payload['event_id'], $payload['event_type']) || ! is_string($payload['event_id']) || ! is_string($payload['event_type'])) {
            return response()->json(['message' => 'Malformed AI provider notification payload.'], 400);
        }

        $namespace = trim((string) config('face_recognition.indexing.account_namespace', 'sightradar-default')) ?: 'sightradar-default';
        $claimed = $store->recordIfNew(new WebhookDeliveryRecord(
            provider: 'sightradar',
            providerAccountNamespace: $namespace,
            idempotencyKey: trim($payload['event_id']),
            eventType: trim($payload['event_type']),
            payloadDigest: hash('sha256', $rawBody),
            status: 'received',
        ));

        if (! $claimed) {
            return response()->json(['status' => 'duplicate_ignored'], 202);
        }

        ProcessFaceWebhookJob::dispatch(
            namespace: $namespace,
            idempotencyKey: trim($payload['event_id']),
            eventType: trim($payload['event_type']),
            payload: $payload,
        )->onConnection(QueueRouting::connectionFor('face_webhooks'))
            ->onQueue(QueueRouting::queueName('face_webhooks'));

        return response()->json(['status' => 'accepted'], 202);
    }
}
