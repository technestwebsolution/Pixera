<?php

/** Local operator entry point; private metadata contains references, never plaintext passwords. */
require dirname(__DIR__).'/vendor/autoload.php';

use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantPrivateFiles;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

try {
    if (PHP_SAPI !== 'cli') {
        throw new RuntimeException('Console execution required.');
    }
    $app = require dirname(__DIR__).'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $file = config('tenancy.operations_file');
    if (! is_string($file) || ! is_file($file) || ! TenantPrivateFiles::isPrivate($file, checkParent: PHP_OS_FAMILY === 'Windows')) {
        throw new RuntimeException('Private operator metadata is unavailable.');
    }
    $metadata = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    $connection = config('database.connections.'.config('database.default'));
    if ($metadata['format'] !== 1 || config('database.default') !== config('tenancy.central_connection') || ! in_array(config('tenancy.central_connection'), ['central', 'pgsql'], true) || $connection['driver'] !== 'pgsql'
        || $connection['host'] !== $metadata['host'] || (int) $connection['port'] !== $metadata['port']
        || $connection['database'] !== $metadata['database'] || $connection['username'] !== $metadata['central_runtime']) {
        throw new RuntimeException('Operator target differs from the reviewed deployment.');
    }
    $role = DB::selectOne('SELECT rolsuper,rolcreatedb,rolcreaterole FROM pg_roles WHERE rolname=current_user');
    if ($role->rolsuper || $role->rolcreatedb || $role->rolcreaterole) {
        throw new RuntimeException('Ordinary central runtime must be restricted.');
    }
    $command = $argv[1] ?? '';
    $allowed = ['tenants:provision', 'tenants:migrate', 'tenants:backup', 'tenants:restore', 'tenants:import-legacy', 'tenants:import-media', 'tenants:audit-publish', 'tenants:work', 'queue:work'];
    if (! in_array($command, $allowed, true) || (app()->environment('production') && $command === 'queue:work')) {
        throw new RuntimeException('Choose a reviewed tenant operational command.');
    }
    $arguments = array_slice($argv, 2);
    if ($command === 'queue:work') {
        foreach ($arguments as $argument) {
            if (! in_array($argument, ['--once', '--stop-when-empty'], true)) {
                throw new RuntimeException('Provisioning worker options are restricted.');
            }
        }
        $arguments = ['database', '--queue=tenant-provisioning', '--tries=3', '--timeout=600', '--sleep=2', ...$arguments];
    }
    $environment = ['PIXERA_PROVISIONING_WORKER' => 'true'];
    foreach (['provisioner', 'migrator', 'backup'] as $kind) {
        if (! Str::isUuid($metadata[$kind.'_reference'])) {
            throw new RuntimeException('Invalid operational secret reference.');
        }
        $environment['PIXERA_'.strtoupper($kind).'_SECRET_REFERENCE'] = $metadata[$kind.'_reference'];
    }
    $process = new Process([PHP_BINARY, 'artisan', $command, ...$arguments, '--no-interaction'], dirname(__DIR__), $environment);
    $process->setTimeout(in_array($command, ['queue:work', 'tenants:work'], true) ? null : 300);
    $process->run(function (string $type, string $output): void {
        echo $output;
    });
    exit($process->getExitCode() ?? 1);
} catch (Throwable) {
    fwrite(STDERR, "Tenant operator preflight failed; no unreviewed operation was started.\n");
    exit(1);
}
