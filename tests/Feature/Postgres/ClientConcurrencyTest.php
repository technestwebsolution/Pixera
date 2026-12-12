<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('PostgreSQL agency locking serializes simultaneous CRM writes', function () {
    if (getenv('PIXERA_PGSQL_WRITE_TESTS_APPROVED') !== 'yes') {
        $this->markTestSkipped('Separate guarded PostgreSQL write-test approval required.');
    }
    if (! defined('STORIX_PGSQL_TESTING') || DB::getDriverName() !== 'pgsql' || DB::connection()->getDatabaseName() !== 'storix_testing') {
        throw new RuntimeException('Dedicated guarded testing target required.');
    }
    if (! Schema::hasTable('crm_clients')) {
        $this->markTestIncomplete('Clients testing schema must be separately migrated.');
    }
    $id = DB::table('agencies')->value('id');
    if (! $id) {
        $this->markTestIncomplete('A committed synthetic agency fixture is required for two-connection locking.');
    }
    config(['database.connections.client_lock_probe' => config('database.connections.pgsql')]);
    $probe = DB::connection('client_lock_probe');
    DB::beginTransaction();
    $probe->beginTransaction();
    try {
        DB::table('agencies')->where('id', $id)->lockForUpdate()->firstOrFail();
        $probe->statement("SET LOCAL lock_timeout = '100ms'");
        expect(fn () => $probe->table('agencies')->where('id', $id)->lockForUpdate()->first())->toThrow(QueryException::class);
    } finally {
        $probe->rollBack();
        DB::rollBack();
        DB::purge('client_lock_probe');
    }
});
