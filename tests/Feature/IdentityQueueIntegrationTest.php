<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\IdentityAndOrganizations\Jobs\DeliverIdentityMail;
use Illuminate\Support\Facades\Crypt;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\JobPayload;
use Laravel\Horizon\RedisQueue;

test('Horizon dashboard and queue APIs deny access even in local environments', function (string $environment) {
    if (! class_exists(Horizon::class)) {
        test()->markTestSkipped('Laravel Horizon package is not installed in Windows-native runtime.');
    }

    config(['session.driver' => 'array']);
    $this->app->detectEnvironment(fn () => $environment);
    try {
        $this->get('/horizon')->assertForbidden();
        $this->getJson('/horizon/api/stats')->assertForbidden();
        $this->actingAs(User::factory()->make(['id' => 7]))
            ->getJson('/horizon/api/jobs/pending')->assertForbidden();
    } finally {
        $this->app->detectEnvironment(fn () => 'testing');
    }
})->with(['local', 'production']);

test('Horizon Redis payloads encrypt identity proof and retain safe retry limits', function () {
    if (! class_exists(Horizon::class)) {
        test()->markTestSkipped('Laravel Horizon package is not installed in Windows-native runtime.');
    }

    $secret = 'synthetic-confidential-identity-proof';
    $job = new DeliverIdentityMail('email_verification', '7', hash('sha256', $secret), $secret);
    $queue = app('queue')->connection('redis');
    expect($queue)->toBeInstanceOf(RedisQueue::class);
    $serialized = (new ReflectionMethod($queue, 'createPayload'))->invoke($queue, $job, 'default');
    $payload = (new JobPayload($serialized))->prepare($job);

    $supervisor = config('horizon.defaults.supervisor-1') ?? config('horizon.defaults.supervisor-default');

    expect($payload->value)->not->toContain($secret);
    $decoded = json_decode($payload->value, true, flags: JSON_THROW_ON_ERROR);
    expect($decoded['maxTries'])->toBe(3);
    expect(Crypt::decryptString($decoded['data']['command']))->toContain($secret);
    expect($decoded['timeout'])->toBeLessThan($supervisor['timeout']);
    expect($supervisor['timeout'])->toBeLessThan(config('queue.connections.redis.retry_after'));
    expect(config('queue.connections.redis.after_commit'))->toBeTrue();
    expect($supervisor['queue'])->toContain(config('queue.connections.redis.queue'));
});
