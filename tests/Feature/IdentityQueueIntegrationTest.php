<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\IdentityAndOrganizations\Jobs\DeliverIdentityMail;
use Illuminate\Support\Facades\Crypt;
use Laravel\Horizon\JobPayload;
use Laravel\Horizon\RedisQueue;

test('Horizon dashboard and queue APIs deny access even in local environments', function (string $environment) {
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
    $secret = 'synthetic-confidential-identity-proof';
    $job = new DeliverIdentityMail('email_verification', '7', hash('sha256', $secret), $secret);
    $queue = app('queue')->connection('redis');
    expect($queue)->toBeInstanceOf(RedisQueue::class);
    $serialized = (new ReflectionMethod($queue, 'createPayload'))->invoke($queue, $job, 'default');
    $payload = (new JobPayload($serialized))->prepare($job);

    expect($payload->value)->not->toContain($secret);
    $decoded = json_decode($payload->value, true, flags: JSON_THROW_ON_ERROR);
    expect(Crypt::decryptString($decoded['data']['command']))->toContain($secret);
    expect($decoded['maxTries'])->toBe(3);
    expect($decoded['timeout'])->toBeLessThan(config('horizon.defaults.supervisor-1.timeout'));
    expect(config('horizon.defaults.supervisor-1.timeout'))->toBeLessThan(config('queue.connections.redis.retry_after'));
    expect(config('queue.connections.redis.after_commit'))->toBeTrue();
    expect(config('horizon.defaults.supervisor-1.queue'))->toContain(config('queue.connections.redis.queue'));
});
