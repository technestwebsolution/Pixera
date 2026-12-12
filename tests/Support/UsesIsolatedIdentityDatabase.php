<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;

/** Fail closed before the opt-in SQLite workflow suite can refresh any database. */
trait UsesIsolatedIdentityDatabase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertIsolatedIdentityDatabase();
    }

    public function assertIsolatedIdentityDatabase(): void
    {
        if (! $this->app->environment('testing') || $this->app->configurationIsCached()
            || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:'
            || ! in_array(config('database.connections.sqlite.url'), [null, ''], true)) {
            throw new RuntimeException('Identity workflow tests require uncached isolated in-memory SQLite.');
        }
    }
}
