<?php

/** Disposable PostgreSQL integration runner. Never connects to the owner's server. */
require dirname(__DIR__).'/vendor/autoload.php';

use App\Modules\IdentityAndOrganizations\Services\Tenancy\PixeraAuthenticationRules;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TableOwnership;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantPrivateFiles;
use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantSecrets;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

$repo = dirname(__DIR__);
$root = sys_get_temp_dir().'/pixera-tenancy-test-'.bin2hex(random_bytes(12));
$windows = PHP_OS_FAMILY === 'Windows';
$bin = $windows ? 'C:/Program Files/PostgreSQL/18/bin/' : '/opt/homebrew/bin/';
$faceOnly = in_array('--face', $argv, true);
if (is_file($repo.'/bootstrap/cache/config.php') || getenv('APP_CONFIG_CACHE')) {
    throw new RuntimeException('Cached configuration is prohibited for disposable tests.');
}
umask(0077);
if (! mkdir($root, 0700)) {
    throw new RuntimeException('Could not create a fresh private cluster directory.');
}
if ($windows) {
    (new Process(['icacls', realpath($root), '/inheritance:r', '/grant:r', getenv('USERNAME').':(OI)(CI)F', '*S-1-5-18:(OI)(CI)F']))->mustRun();
    if (! TenantPrivateFiles::isPrivate($root)) {
        throw new RuntimeException('Private directory required.');
    }
}
$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if ($socket === false) {
    throw new RuntimeException('A disposable loopback port is required.');
}
$port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
fclose($socket);
if (in_array($port, [5432, 5433], true)) {
    throw new RuntimeException('Active PostgreSQL port is prohibited.');
}
$passwords = [];
foreach (['pixera_test_bootstrap', 'pixera_migrator', 'pixera_provisioner', 'pixera_central_runtime', 'pixera_backup'] as $role) {
    $passwords[$role] = bin2hex(random_bytes(32));
}
file_put_contents($root.'/bootstrap-password', $passwords['pixera_test_bootstrap']);
$started = false;
$run = function (array $command, array $environment = []) use ($repo, $root): void {
    $process = new Process($command, $repo, $environment);
    $process->setTimeout(120);
    $process->run();
    file_put_contents($root.'/operations.log', $process->getOutput().$process->getErrorOutput(), FILE_APPEND);
    if (! $process->isSuccessful()) {
        throw new RuntimeException('Disposable PostgreSQL setup failed; inspect the private operation log.');
    }
};
try {
    $run([$bin.'initdb', '-D', $root.'/cluster', '--username=pixera_test_bootstrap', '--auth-host=scram-sha-256', '--auth-local=scram-sha-256', '--pwfile='.$root.'/bootstrap-password', '--no-locale', '--encoding=UTF8']);
    $run([$bin.'pg_ctl', '-D', $root.'/cluster', '-l', $root.'/postgres.log', '-o', '-p '.$port.' -h 127.0.0.1'.($windows ? '' : " -c unix_socket_directories=''"), '-w', 'start']);
    $started = true;
    $admin = new PDO('pgsql:host=127.0.0.1;port='.$port.';dbname=postgres;sslmode=disable', 'pixera_test_bootstrap', $passwords['pixera_test_bootstrap'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    foreach (['postgres', 'template1'] as $database) {
        $admin->exec('REVOKE ALL ON DATABASE "'.$database.'" FROM PUBLIC');
    }
    foreach (['pixera_migrator', 'pixera_provisioner', 'pixera_central_runtime', 'pixera_backup'] as $role) {
        $privileges = $role === 'pixera_provisioner' ? 'CREATEDB CREATEROLE INHERIT' : 'NOCREATEDB NOCREATEROLE NOINHERIT';
        $admin->exec('CREATE ROLE "'.$role.'" LOGIN NOSUPERUSER '.$privileges.' PASSWORD '.$admin->quote($passwords[$role]));
    }
    $admin->exec('GRANT pixera_migrator TO pixera_provisioner WITH ADMIN OPTION');
    $admin->exec('GRANT CONNECT ON DATABASE postgres TO pixera_provisioner');
    $admin->exec('CREATE DATABASE storix_testing OWNER pixera_migrator TEMPLATE template0');
    $hbaPath = $root.'/cluster/pg_hba.conf';
    $hbaOriginal = file_get_contents($hbaPath);
    file_put_contents($hbaPath, (new PixeraAuthenticationRules)->prepend($hbaOriginal, 'storix_testing'));
    $admin->query('SELECT pg_reload_conf()')->fetchColumn();
    if ((int) $admin->query('SELECT count(*) FROM pg_hba_file_rules WHERE error IS NOT NULL')->fetchColumn() !== 0) {
        throw new RuntimeException('Scoped SCRAM authentication rule validation failed.');
    }
    $admin->exec('REVOKE ALL ON DATABASE storix_testing FROM PUBLIC');
    $admin->exec('GRANT CONNECT ON DATABASE storix_testing TO pixera_central_runtime');
    $token = bin2hex(random_bytes(16));
    $admin->exec('COMMENT ON DATABASE storix_testing IS '.$admin->quote('pixera-disposable-test:'.$token));
    $key = 'base64:'.base64_encode(random_bytes(32));
    $environment = ['APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_KEY' => $key, 'DB_CONNECTION' => 'central', 'DB_URL' => '',
        'DB_HOST' => '127.0.0.1', 'DB_PORT' => (string) $port, 'DB_DATABASE' => 'storix_testing', 'DB_USERNAME' => 'pixera_migrator',
        'DB_PASSWORD' => $passwords['pixera_migrator'], 'DB_SSLMODE' => 'disable', 'PIXERA_TENANCY_ENABLED' => 'false',
        'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array'];
    $run([PHP_BINARY, 'artisan', 'migrate', '--database=central', '--force', '--no-interaction'], $environment);
    $migration = new PDO('pgsql:host=127.0.0.1;port='.$port.';dbname=storix_testing;sslmode=disable', 'pixera_migrator', $passwords['pixera_migrator'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $migration->exec('REVOKE CREATE ON SCHEMA public FROM PUBLIC');
    $migration->exec('GRANT USAGE ON SCHEMA public TO pixera_central_runtime');
    foreach (array_diff(TableOwnership::CENTRAL, ['migrations']) as $table) {
        $migration->exec('GRANT SELECT,INSERT,UPDATE,DELETE ON TABLE public."'.$table.'" TO pixera_central_runtime');
    }
    $migration->exec('GRANT SELECT ON public.migrations TO pixera_central_runtime');
    $migration->exec('GRANT SELECT,INSERT ON public.identity_audit_events TO pixera_central_runtime');
    $migration->exec('GRANT USAGE,SELECT ON ALL SEQUENCES IN SCHEMA public TO pixera_central_runtime');
    $migration->exec('GRANT CONNECT ON DATABASE storix_testing TO pixera_backup');
    $migration->exec('GRANT USAGE ON SCHEMA public TO pixera_backup');
    $migration->exec('GRANT SELECT ON ALL TABLES IN SCHEMA public TO pixera_backup');
    foreach ($environment as $name => $value) {
        putenv($name.'='.$value);
        $_ENV[$name] = $_SERVER[$name] = $value;
    }
    $app = require $repo.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    config(['tenancy.secret_root' => $root.'/secrets']);
    $references = [];
    foreach (['provisioner', 'migrator', 'backup'] as $kind) {
        $references[$kind] = (string) Str::uuid();
        app(TenantSecrets::class)->create($references[$kind], ['username' => 'pixera_'.$kind, 'password' => $passwords['pixera_'.$kind], 'database' => 'postgres']);
    }
    $manifest = ['root' => $root, 'host' => '127.0.0.1', 'port' => $port, 'database' => 'storix_testing', 'username' => 'pixera_central_runtime',
        'password' => $passwords['pixera_central_runtime'], 'app_key' => $key, 'token' => $token,
        'provisioner_reference' => $references['provisioner'], 'migrator_reference' => $references['migrator'], 'backup_reference' => $references['backup']];
    file_put_contents($root.'/manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
    echo "Disposable storix_testing on 127.0.0.1:$port as pixera_central_runtime".PHP_EOL;
    $testEnvironment = ['PIXERA_TENANCY_TEST_APPROVED' => 'yes', 'PIXERA_TENANCY_TEST_MANIFEST' => $root.'/manifest.json', 'PGSQL_TEST_APPROVED' => 'no'];
    $testEnvironment['PIXERA_PG_DUMP'] = $bin.'pg_dump';
    $testEnvironment['PIXERA_PG_RESTORE'] = $bin.'pg_restore';
    $command = [PHP_BINARY, 'vendor/bin/pest', '--configuration=phpunit.tenancy.xml', '--compact'];
    $suites = $faceOnly ? [['--filter=isolates gallery uploads|routes authenticated gallery'], ['tests/Feature/Postgres/FaceRecognition/MediaAndFacePersistenceTest.php']] : [[]];
    $code = 0;
    foreach ($suites as $index => $arguments) {
        if ($index === 1) {
            // Exercise the historical schema only after tenant isolation tests have finished.
            $migration->exec('GRANT SELECT,INSERT,UPDATE,DELETE ON ALL TABLES IN SCHEMA public TO pixera_central_runtime');
            $migration->exec('GRANT TRUNCATE ON TABLE public.cache TO pixera_central_runtime');
            $testEnvironment['PIXERA_PGSQL_WRITE_TESTS_APPROVED'] = 'yes';
        }
        $process = new Process([...$command, ...$arguments], $repo, $testEnvironment);
        $process->setTimeout($windows ? 900 : 360);
        $process->run();
        $output = $process->getOutput().$process->getErrorOutput();
        file_put_contents($root.'/test-results.log', $output, FILE_APPEND);
        echo $output;
        $code = max($code, $process->getExitCode() ?? 1);
    }
    echo 'Private test evidence: '.$root.PHP_EOL;
} catch (Throwable $failure) {
    fwrite(STDERR, 'Isolated tenancy test runner failed ('.$failure::class.'); private diagnostics: '.$root.PHP_EOL);
    $code = 1;
} finally {
    if ($started) {
        try {
            $run([$bin.'pg_ctl', '-D', $root.'/cluster', '-w', 'stop', '-m', 'fast']);
        } catch (Throwable) {
            fwrite(STDERR, 'Disposable cluster shutdown requires attention: '.$root.PHP_EOL);
            $code = 1;
        }
    }
}
exit($code ?? 1);
