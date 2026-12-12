<?php

use App\Modules\IdentityAndOrganizations\Services\DevelopmentEnvironment;
use Dotenv\Dotenv;

test('development preparation disables debug while preserving every other parsed setting', function (string $debug) {
    $contents = "# Synthetic deployment fixture\nAPP_ENV=staging\nAPP_KEY=synthetic-key-not-a-real-app-key\nDB_PASSWORD='synthetic password # with spaces'\nPROVIDER_SECRET=synthetic-placeholder\nAPP_DEBUG={$debug}\nSESSION_SECURE_COOKIE=true\n";
    $prepared = DevelopmentEnvironment::disableDebug($contents);
    $before = Dotenv::parse($contents);
    $after = Dotenv::parse($prepared);
    expect($after['APP_DEBUG'])->toBe('false');
    unset($before['APP_DEBUG'], $after['APP_DEBUG']);
    expect($after)->toBe($before);
})->with(['true', 'false', 'TRUE', '(true)', '1', '"true"', "'true'"]);

test('development preparation handles a missing setting and removes duplicate debug declarations', function () {
    foreach (["APP_ENV=staging\r\n", "APP_DEBUG=true\nAPP_ENV=staging\nexport APP_DEBUG=1\n"] as $contents) {
        $prepared = DevelopmentEnvironment::disableDebug($contents);
        expect(Dotenv::parse($prepared))->toBe(['APP_ENV' => 'staging', 'APP_DEBUG' => 'false'])
            ->and(substr_count($prepared, 'APP_DEBUG='))->toBe(1);
    }
});

test('development preparation rejects interpolation that would change another setting', function () {
    $contents = 'APP_DEBUG=true'."\n".'DEPENDENT_SETTING=${APP_DEBUG}'."\n";
    expect(fn () => DevelopmentEnvironment::disableDebug($contents))->toThrow(RuntimeException::class, 'refuses changes');
});

test('development preparation rejects debug-like text inside a private multiline value without exposing it', function () {
    $contents = "APP_ENV=staging\nPRIVATE_VALUE=\"synthetic first line\nAPP_DEBUG=synthetic-private-value\nsynthetic last line\"\nAPP_DEBUG=true\n";
    expect(fn () => DevelopmentEnvironment::disableDebug($contents))->toThrow(RuntimeException::class, 'refuses changes');
});

test('development preparation sanitizes invalid environment errors', function () {
    try {
        DevelopmentEnvironment::disableDebug('PRIVATE_VALUE="synthetic-sensitive-unclosed');
        test()->fail('Malformed settings must be rejected.');
    } catch (RuntimeException $error) {
        expect($error->getMessage())->not->toContain('synthetic-sensitive')
            ->and($error->getPrevious())->toBeNull();
    }
});

test('development deployment refuses credential key and unrelated setting changes', function (array $after) {
    $before = ['APP_DEBUG' => 'true', 'APP_KEY' => 'synthetic-original-key', 'DB_PASSWORD' => 'synthetic-original-password', 'APP_ENV' => 'staging'];
    expect(fn () => DevelopmentEnvironment::assertUnchangedExceptDebug($before, $after))->toThrow(RuntimeException::class, 'refuses changes');
})->with([
    [['APP_DEBUG' => 'false', 'APP_KEY' => 'synthetic-changed-key', 'DB_PASSWORD' => 'synthetic-original-password', 'APP_ENV' => 'staging']],
    [['APP_DEBUG' => 'false', 'APP_KEY' => 'synthetic-original-key', 'DB_PASSWORD' => 'synthetic-changed-password', 'APP_ENV' => 'staging']],
    [['APP_DEBUG' => 'false', 'APP_KEY' => 'synthetic-original-key', 'DB_PASSWORD' => 'synthetic-original-password', 'APP_ENV' => 'production']],
]);
