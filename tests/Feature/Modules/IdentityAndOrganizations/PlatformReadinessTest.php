<?php

declare(strict_types=1);
use Illuminate\Support\Facades\DB;

test('disabled platform login is a stateless shell while protected APIs stay unregistered', function () {
    $this->withoutVite();
    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });
    $this->get('/platform/login')->assertOk()->assertViewIs('app')->assertSee('data-platform-enabled="false"', false);
    $this->getJson('/api/v1/platform/dashboard')->assertNotFound();
    $this->get('/platform/dashboard')->assertNotFound();
    expect($queries)->toBe(0)->and(config('platform.enabled'))->toBeFalse()->and(config('platform.provisioning_enabled'))->toBeFalse()->and(config('platform.identity_policy'))->toBe('');
});
