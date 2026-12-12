<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Foundation\Testing\WithCachedConfig;
use Illuminate\Foundation\Testing\WithCachedRoutes;
use Tests\Support\PostgresTestEnvironment;
use Tests\Support\TenancyPostgresEnvironment;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        if (defined('PIXERA_TENANCY_PG_TESTING')) {
            $app = require dirname(__DIR__).'/bootstrap/app.php';
            TenancyPostgresEnvironment::guard($app, TenancyPostgresEnvironment::load());
            $app->make(Kernel::class)->bootstrap();

            return $app;
        }
        if (defined('STORIX_PGSQL_TESTING') === false) {
            $this->traitsUsedByTest = class_uses_recursive(static::class);
            $app = require dirname(__DIR__).'/bootstrap/app.php';
            $app->afterBootstrapping(LoadConfiguration::class, function (Application $app): void {
                if (! $app->environment('testing') || $app->configurationIsCached()
                    || $app['config']->get('database.default') !== 'sqlite'
                    || $app['config']->get('database.connections.sqlite.database') !== ':memory:'
                    || ! in_array($app['config']->get('database.connections.sqlite.url'), [null, ''], true)) {
                    throw new \RuntimeException('The ordinary suite requires isolated in-memory SQLite.');
                }
                $sqlite = $app['config']->get('database.connections.sqlite');
                $app['config']->set('database.connections', ['sqlite' => $sqlite]);
            });
            $app->make(Kernel::class)->bootstrap();

            return $app;
        }

        $expected = PostgresTestEnvironment::load(dirname(__DIR__));
        $this->traitsUsedByTest = class_uses_recursive(static::class);
        if (isset($this->traitsUsedByTest[WithCachedConfig::class]) || isset($this->traitsUsedByTest[WithCachedRoutes::class])) {
            throw new \RuntimeException('Cached test bootstrap traits are prohibited for PostgreSQL tests.');
        }

        $app = require dirname(__DIR__).'/bootstrap/app.php';
        PostgresTestEnvironment::guardApplication($app, $expected);
        $app->make(Kernel::class)->bootstrap();
        PostgresTestEnvironment::assertApplicationConfiguration($app, $expected);
        PostgresTestEnvironment::verifyServer($app['db']->connection()->getPdo(), $expected);

        return $app;
    }
}
