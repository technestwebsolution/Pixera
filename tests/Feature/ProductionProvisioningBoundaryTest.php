<?php

use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantProvisioning;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

final class ProvisioningBoundaryProbe implements ShouldQueue
{
    public static bool $executed = false;

    public function handle(): void
    {
        self::$executed = true;
    }
}

function useProvisioningBoundaryDatabase(): void
{
    config([
        'database.connections.provisioning_boundary' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        'tenancy.central_connection' => 'provisioning_boundary',
        'tenancy.provisioning.enabled' => true,
        'queue.connections.database.connection' => 'provisioning_boundary',
    ]);
    app()->instance('env', 'production');
}

afterEach(function () {
    DB::purge('provisioning_boundary');
    app()->instance('env', 'testing');
    ProvisioningBoundaryProbe::$executed = false;
});

it('leaves arbitrary database queue payloads untouched in production', function () {
    useProvisioningBoundaryDatabase();
    $db = DB::connection('provisioning_boundary');
    $db->statement('CREATE TABLE tenant_provisioning_operations (id TEXT, tenant_id TEXT, status TEXT, attempts INTEGER, lease_expires_at TEXT, created_at TEXT)');
    $db->statement('CREATE TABLE jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, queue TEXT, payload TEXT, attempts INTEGER, reserved_at INTEGER, available_at INTEGER, created_at INTEGER)');
    Queue::connection('database')->pushOn('tenant-provisioning', new ProvisioningBoundaryProbe);

    expect(Artisan::call('tenants:work', ['--once' => true]))->toBe(0)
        ->and(ProvisioningBoundaryProbe::$executed)->toBeFalse()
        ->and($db->table('jobs')->where('queue', 'tenant-provisioning')->count())->toBe(1);
});

it('rejects malformed durable operations before provisioning resources', function (string $table, string $field, string|int $value) {
    useProvisioningBoundaryDatabase();
    $db = DB::connection('provisioning_boundary');
    $pdo = $db->getPdo();
    $pdo->sqliteCreateFunction('hashtextextended', fn () => 1, 2);
    $pdo->sqliteCreateFunction('pg_try_advisory_lock', fn () => 1, 1);
    $pdo->sqliteCreateFunction('pg_advisory_unlock', fn () => 1, 1);
    $db->statement('CREATE TABLE tenant_databases (id TEXT, agency_id TEXT, secret_reference TEXT, placement TEXT, database_name TEXT, status TEXT)');
    $db->statement('CREATE TABLE tenant_provisioning_operations (tenant_id TEXT, status TEXT, attempts INTEGER, lease_expires_at TEXT)');
    $db->statement('CREATE TABLE agencies (id TEXT)');
    $tenant = '11111111-1111-4111-8111-111111111111';
    $agency = '22222222-2222-4222-8222-222222222222';
    $db->table('agencies')->insert(['id' => $agency]);
    $db->table('tenant_databases')->insert(['id' => $tenant, 'agency_id' => $agency, 'secret_reference' => $agency,
        'placement' => 'local', 'database_name' => 'pixera_tenant_'.str_replace('-', '', $tenant), 'status' => 'pending']);
    $db->table('tenant_provisioning_operations')->insert(['tenant_id' => $tenant, 'status' => 'pending', 'attempts' => 0]);
    $db->table($table)->update([$field => $value]);

    expect(fn () => app(TenantProvisioning::class)->provision($tenant, validatePending: true))
        ->toThrow(RuntimeException::class, 'Invalid pending tenant operation.');
    expect($db->table('tenant_provisioning_operations')->value('attempts'))->toBe($field === 'attempts' ? $value : 0);
})->with([
    'database name' => ['tenant_databases', 'database_name', 'unexpected_database'],
    'placement' => ['tenant_databases', 'placement', 'remote'],
    'secret reference' => ['tenant_databases', 'secret_reference', 'invalid'],
    'missing agency' => ['tenant_databases', 'agency_id', '33333333-3333-4333-8333-333333333333'],
    'tenant status' => ['tenant_databases', 'status', 'maintenance'],
    'operation status' => ['tenant_provisioning_operations', 'status', 'unknown'],
    'attempt limit' => ['tenant_provisioning_operations', 'attempts', 3],
]);

it('only initializes schema four with an empty registry and approval', function () {
    $guard = require base_path('scripts/production-tenant-schema-guard.php');

    expect($guard('', '4', false, true))->toBeTrue()
        ->and($guard('', '4', true, true))->toBeFalse()
        ->and($guard('', '4', false, false))->toBeFalse()
        ->and($guard('3', '4', false, true))->toBeFalse()
        ->and($guard('4', '4', true, false))->toBeTrue()
        ->and($guard('4', '5', false, true))->toBeFalse();
});
