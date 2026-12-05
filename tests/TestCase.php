<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Foundation\Testing\WithCachedConfig;
use Illuminate\Foundation\Testing\WithCachedRoutes;
use Tests\Support\PostgresTestEnvironment;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        if (defined('STORIX_PGSQL_TESTING') === false) {
            return parent::createApplication();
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
