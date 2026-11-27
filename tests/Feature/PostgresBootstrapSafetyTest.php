<?php

use Illuminate\Container\Container;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Bootstrap\RegisterProviders;
use Illuminate\Support\Facades\Facade;
use Tests\Support\GuardedPostgresConnector;
use Tests\Support\PostgresTestEnvironment;

test('unsafe configuration stops bootstrap before providers can access a database', function (string $key, mixed $value) {
    $expected = [
        'driver' => 'pgsql', 'host' => '127.0.0.1', 'port' => '5432',
        'database' => 'storix_testing', 'username' => 'storix_test_user',
        'password' => 'synthetic-test-password', 'sslmode' => 'require',
    ];
    $providersReached = false;
    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    $app->afterBootstrapping(LoadConfiguration::class, function (Application $app) use ($expected, $key, $value): void {
        $app['config']->set('database.default', 'pgsql');
        $app['config']->set('database.connections.pgsql', array_merge($expected, [$key => $value]));
    });
    PostgresTestEnvironment::guardApplication($app, $expected);
    $app->beforeBootstrapping(RegisterProviders::class, function () use (&$providersReached): void {
        $providersReached = true;
    });

    try {
        expect(fn () => $app->make(Kernel::class)->bootstrap())
            ->toThrow(RuntimeException::class, 'PostgreSQL connection overrides are prohibited in tests.');
        expect($providersReached)->toBeFalse();
    } finally {
        Container::setInstance($this->app);
        Facade::setFacadeApplication($this->app);
    }
})->with([
    ['connect_via_database', 'storix'],
    ['connect_via_port', '5433'],
    ['server_options', ['role' => 'postgres']],
]);

test('the approved configuration is isolated and its connector guarded before providers register', function () {
    $expected = [
        'driver' => 'pgsql', 'host' => '127.0.0.1', 'port' => '5432',
        'database' => 'storix_testing', 'username' => 'storix_test_user',
        'password' => 'synthetic-test-password', 'sslmode' => 'require',
    ];
    $snapshot = [];
    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    $app->afterBootstrapping(LoadConfiguration::class, function (Application $app) use ($expected): void {
        $app['config']->set('database.default', 'pgsql');
        $app['config']->set('database.connections.pgsql', $expected);
    });
    PostgresTestEnvironment::guardApplication($app, $expected);
    $app->beforeBootstrapping(RegisterProviders::class, function (Application $app) use (&$snapshot): void {
        $snapshot = [
            'connections' => array_keys($app['config']->get('database.connections')),
            'connector' => $app->make('db.connector.pgsql'),
        ];
        throw new RuntimeException('Stop before provider registration; do not connect.');
    });

    try {
        expect(fn () => $app->make(Kernel::class)->bootstrap())
            ->toThrow(RuntimeException::class, 'Stop before provider registration; do not connect.');
        expect($snapshot['connections'])->toBe(['pgsql'])
            ->and($snapshot['connector'])->toBeInstanceOf(GuardedPostgresConnector::class);
    } finally {
        Container::setInstance($this->app);
        Facade::setFacadeApplication($this->app);
    }
});
