<?php

use App\Modules\IdentityAndOrganizations\Services\Tenancy\TableOwnership;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__).'/vendor/autoload.php';

try {
    if (PHP_SAPI !== 'cli' || count($argv) !== 2 || ! in_array($argv[1], ['--apply', '--check'], true)) {
        throw new RuntimeException;
    }
    if ($argv[1] === '--apply') {
        $release = realpath(dirname(__DIR__));
        $approval = '/etc/pixera-production-worker/cutover-sha';
        $directory = dirname($approval);
        $sha = $release ? basename($release) : '';
        if (! preg_match('/\A[0-9a-f]{40}\z/', $sha) || $release !== '/opt/pixera-production-worker/releases/'.$sha
            || is_link($directory) || is_link($approval)
            || ! is_file($approval) || ! is_dir($directory)
            || fileowner($directory) !== 0 || (fileperms($directory) & 07777) !== 0755
            || fileowner($approval) !== 0 || (fileperms($approval) & 07777) !== 0644
            || trim(file_get_contents($approval)) !== $sha) {
            throw new RuntimeException;
        }
    }
    $app = require dirname(__DIR__).'/bootstrap/app.php';
    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();
    if (PHP_SAPI !== 'cli' || app()->environment() !== 'production'
        || ! config('tenancy.provisioning.enabled') || ! config('tenancy.shared_runtime_vault')
        || config('database.default') !== 'pgsql' || config('tenancy.central_connection') !== 'pgsql') {
        throw new RuntimeException;
    }
    $connection = DB::connection('pgsql');
    $identity = $connection->selectOne('SELECT current_database() AS db, current_user AS usr');
    if ($identity->db !== 'pixera_db' || $identity->usr !== 'pixera_user') {
        throw new RuntimeException;
    }
    $marker = storage_path('app/private/production-cutover.json');
    $check = static function (array $agencies) use ($connection): void {
        foreach ($agencies as $agency) {
            $tenant = $connection->table('tenant_databases')->where('agency_id', $agency)->first();
            if (! $tenant || $tenant->status !== 'ready' || $tenant->health !== 'verified'
                || $tenant->legacy_imported_at === null || $tenant->verified_at === null
                || (int) $tenant->schema_version !== config('tenancy.schema_version')) {
                throw new RuntimeException;
            }
        }
    };
    if ($argv[1] === '--check' && is_file($marker)) {
        $agencies = json_decode(file_get_contents($marker), true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($agencies) || count($agencies) !== 12) {
            throw new RuntimeException;
        }
        $check($agencies);
        echo "Production cutover readiness verified.\n";
        exit(0);
    }
    if ($argv[1] !== '--apply' || is_file($marker) || ! app()->isDownForMaintenance()) {
        throw new RuntimeException;
    }
    $agencies = $connection->table('agencies')->orderBy('id')->pluck('id')->all();
    if (count($agencies) !== 12) {
        throw new RuntimeException;
    }
    // The legacy importer handles the base tables; later tables must be empty.
    foreach ([...TableOwnership::PAYMENTS, ...TableOwnership::CASHBOOK, ...TableOwnership::TASKS] as $table) {
        if ($connection->table($table)->exists()) {
            throw new RuntimeException;
        }
    }
    $hasMedia = false;
    foreach (TableOwnership::MEDIA as $table) {
        $hasMedia = $hasMedia || $connection->table($table)->exists();
    }
    $version = config('tenancy.schema_version');
    if ($hasMedia && $version !== 5) {
        throw new RuntimeException;
    }
    foreach ($agencies as $agency) {
        $tenant = $connection->table('tenant_databases')->where('agency_id', $agency)->first();
        if ($tenant && $tenant->legacy_imported_at !== null) {
            continue;
        }
        if ($kernel->call('tenants:provision', ['--agency' => $agency]) !== 0
            || $kernel->call('tenants:import-legacy', ['agency' => $agency]) !== 0) {
            throw new RuntimeException;
        }
    }
    if ($hasMedia) {
        // The existing media importer requires its runtime to be paused.
        config(['media.tenant_runtime_enabled' => false]);
        foreach ($agencies as $agency) {
            if ($kernel->call('tenants:import-media', ['--agency' => $agency]) !== 0) {
                throw new RuntimeException;
            }
        }
    }
    $check($agencies);
    if (! is_dir(dirname($marker)) || file_put_contents($marker, json_encode($agencies, JSON_THROW_ON_ERROR), LOCK_EX) === false) {
        throw new RuntimeException;
    }
    chmod($marker, 0600);
    echo "Production cutover completed and verified for 12 agencies.\n";
} catch (Throwable) {
    fwrite(STDERR, "Production cutover or readiness check failed. Keep maintenance active; inspect private state.\n");
    exit(1);
}
