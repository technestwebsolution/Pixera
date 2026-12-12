<?php

declare(strict_types=1);
use App\Modules\IdentityAndOrganizations\Models\PlatformAdministrator;
use App\Modules\IdentityAndOrganizations\Services\ProvisionPlatformAdministrator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

beforeEach(function () {
    if (getenv('PIXERA_PGSQL_WRITE_TESTS_APPROVED') !== 'yes') {
        $this->markTestSkipped('Separately approved PostgreSQL write tests are required.');
    }
    if (! defined('STORIX_PGSQL_TESTING') || DB::connection()->getDriverName() !== 'pgsql' || DB::connection()->getDatabaseName() !== 'storix_testing') {
        throw new RuntimeException('Guarded dedicated PostgreSQL profile required.');
    }
    if (! Schema::hasTable('platform_administrators')) {
        $this->markTestIncomplete('Separately authorized platform testing schema is required.');
    }
    if (PlatformAdministrator::exists()) {
        $this->markTestIncomplete('An unused isolated platform bootstrap fixture is required.');
    }
    config(['platform.provisioning_enabled' => true]);
    DB::beginTransaction();
});
afterEach(function () {
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }DB::purge('platform_lock_probe');
});
test('PostgreSQL platform provisioning is atomic and rejects duplicate identity authority and invalid permissions', function () {
    $c = app(ProvisionPlatformAdministrator::class)->execute('Synthetic PG Operator', 'pg-'.Str::uuid().'@example.test', 'synthetic-platform-password', 'synthetic-platform-password');
    expect(DB::table('platform_admin_permissions')->where('administrator_id', $c->administrator)->count())->toBe(12);
    expect(fn () => DB::transaction(fn () => DB::table('platform_administrators')->insert(['user_id' => $c->principal, 'status' => 'active', 'provisioned_via' => 'synthetic'])))->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => DB::table('platform_admin_permissions')->insert(['administrator_id' => $c->administrator, 'permission' => 'unsupported.*'])))->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => DB::table('platform_administrators')->insert(['user_id' => 9223372036854770000, 'status' => 'active', 'provisioned_via' => 'synthetic'])))->toThrow(QueryException::class);
});
test('PostgreSQL serializes competing bootstrap and platform mutations on the control row', function () {
    DB::table('platform_controls')->where('id', 1)->lockForUpdate()->firstOrFail();
    config(['database.connections.platform_lock_probe' => config('database.connections.pgsql')]);
    $other = DB::connection('platform_lock_probe');
    $other->beginTransaction();
    try {
        $other->statement("SET LOCAL lock_timeout = '100ms'");
        expect(fn () => $other->table('platform_controls')->where('id', 1)->lockForUpdate()->firstOrFail())->toThrow(QueryException::class);
    } finally {
        $other->rollBack();
    }
});
test('PostgreSQL bootstrap audit failure rolls back identity permissions and permanent seal', function () {
    DB::listen(function ($query) {
        if (str_contains($query->sql, 'insert into "platform_audit_events"')) {
            throw new RuntimeException('Synthetic audit unavailable');
        }
    });
    expect(fn () => app(ProvisionPlatformAdministrator::class)->execute('Synthetic PG Operator', 'pg-'.Str::uuid().'@example.test', 'synthetic-platform-password', 'synthetic-platform-password'))->toThrow(RuntimeException::class);
    expect(PlatformAdministrator::count())->toBe(0)->and((bool) DB::table('platform_controls')->value('bootstrap_completed'))->toBeFalse();
});
