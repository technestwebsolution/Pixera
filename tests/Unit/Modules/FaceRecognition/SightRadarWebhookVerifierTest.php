<?php

declare(strict_types=1);

use App\Modules\FaceRecognition\DTOs\WebhookDeliveryRecord;
use App\Modules\FaceRecognition\Services\Providers\SightRadarWebhookVerifier;
use Tests\Fakes\FaceRecognition\InMemoryWebhookEventStore;

test('sightradar webhook verifier accepts valid HMAC-SHA256 over timestamp.rawBody within skew window', function () {
    $verifier = new SightRadarWebhookVerifier;
    $signingKey = str_repeat('a', 24);
    $now = 1700000100;
    $ts = '1700000000';
    $body = '{"batch_id":"b1","status":"succeeded"}';
    $sig = hash_hmac('sha256', $ts.'.'.$body, $signingKey);

    expect($verifier->verify($body, $ts, $sig, $signingKey, $now))->toBeTrue();
});

test('sightradar webhook verifier rejects expired timestamp, tampered body, or wrong signature', function () {
    $verifier = new SightRadarWebhookVerifier;
    $signingKey = str_repeat('a', 24);
    $now = 1700000500;
    $ts = '1700000000'; // 500s old > 300s skew
    $body = '{"batch_id":"b1","status":"succeeded"}';
    $sig = hash_hmac('sha256', $ts.'.'.$body, $signingKey);

    expect($verifier->verify($body, $ts, $sig, $signingKey, $now))->toBeFalse();
    expect($verifier->verify($body.' ', '1700000450', hash_hmac('sha256', '1700000450.'.$body, $signingKey), $signingKey, $now))->toBeFalse();
    expect($verifier->verify($body, '1700000450', 'deadbeef', $signingKey, $now))->toBeFalse();
    expect($verifier->verify($body, 'not-an-int', $sig, $signingKey, $now))->toBeFalse();
});

test('webhook event store enforces durable idempotency replay protection and processing status transitions', function () {
    $store = new InMemoryWebhookEventStore;
    $record = new WebhookDeliveryRecord(
        provider: 'sightradar',
        providerAccountNamespace: 'acct-1',
        idempotencyKey: 'wh:job-991',
        eventType: 'batch.photo',
        payloadDigest: hash('sha256', '{"batch_id":"b1"}'),
        status: 'received',
    );

    expect($store->recordIfNew($record))->toBeTrue();
    expect($store->recordIfNew($record))->toBeFalse();

    $store->markStatus('sightradar', 'acct-1', 'wh:job-991', 'processed');
    expect($store->find('sightradar', 'acct-1', 'wh:job-991')?->status)->toBe('processed');
});
