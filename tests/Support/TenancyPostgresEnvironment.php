<?php

namespace Tests\Support;

use App\Modules\IdentityAndOrganizations\Services\Tenancy\TenantPrivateFiles;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use PDO;
use RuntimeException;

final class TenancyPostgresEnvironment
{
    public static function load(): array
    {
        $path = getenv('PIXERA_TENANCY_TEST_MANIFEST');
        $root = realpath(sys_get_temp_dir());
        if (getenv('PIXERA_TENANCY_TEST_APPROVED') !== 'yes' || ! is_string($path) || ! is_file($path)
            || ! TenantPrivateFiles::isPrivate($path, true)
            || ! str_starts_with(realpath($path), $root.DIRECTORY_SEPARATOR.'pixera-tenancy-test-')) {
            throw new RuntimeException('Dedicated tenancy test manifest required.');
        }
        $value = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        if ($value['host'] !== '127.0.0.1' || ! is_int($value['port']) || $value['port'] === 5432
            || $value['port'] < 1024 || $value['port'] > 65535 || $value['database'] !== 'storix_testing'
            || $value['username'] !== 'pixera_central_runtime' || ! preg_match('/\A[a-f0-9]{32}\z/', $value['token'])) {
            throw new RuntimeException('Unsafe architecture test target.');
        }

        return $value;
    }

    public static function guard(Application $app, array $manifest): void
    {
        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app) use ($manifest): void {
            if (! $app->environment('testing') || $app->configurationIsCached()
                || $app['config']->get('database.default') !== 'central') {
                throw new RuntimeException('Architecture tests require uncached isolated central configuration.');
            }
            $connection = ['driver' => 'pgsql', 'host' => $manifest['host'], 'port' => $manifest['port'],
                'database' => $manifest['database'], 'username' => $manifest['username'], 'password' => $manifest['password'],
                'charset' => 'utf8', 'prefix' => '', 'search_path' => 'public', 'sslmode' => 'disable', 'timezone' => 'UTC'];
            $app['config']->set('database.connections', ['central' => $connection, 'pgsql' => $connection]);
            foreach (['identity.runtime_enabled', 'identity.administration_enabled', 'identity.settings_configuration_enabled', 'bookings.enabled', 'clients.enabled', 'leads.enabled', 'quotations.enabled', 'workforce.enabled', 'workforce.attendance_enabled'] as $flag) {
                $app['config']->set($flag, true);
            }
            foreach (['face_recognition.enabled', 'media.google_drive.enabled', 'media.google_drive.sync_enabled', 'media.tenant_runtime_enabled', 'media.local_uploads.enabled'] as $flag) {
                $app['config']->set($flag, false);
            }
            $app['config']->set('tenancy.central_connection', 'central');
            $app['config']->set('tenancy.placement.local', ['host' => $manifest['host'], 'port' => $manifest['port'], 'sslmode' => 'disable']);
            $app['config']->set('tenancy.secret_root', $manifest['root'].'/secrets');
            $app['config']->set('tenancy.backup_root', $manifest['root'].'/backups');
            foreach (['local' => 'private', 'public' => 'public'] as $disk => $folder) {
                $path = $manifest['root'].'/media/'.$folder;
                if (! is_dir($path)) {
                    mkdir($path, 0700, true);
                }
                $app['config']->set('filesystems.disks.'.$disk.'.root', $path);
            }
            $app['config']->set('tenancy.provisioning.enabled', true);
            $app['config']->set('tenancy.provisioning.provisioner_reference', $manifest['provisioner_reference']);
            $app['config']->set('tenancy.provisioning.migrator_reference', $manifest['migrator_reference']);
            $app['config']->set('tenancy.provisioning.backup_reference', $manifest['backup_reference']);
            $app->bind('db.connector.pgsql', fn () => new TenancyGuardedPostgresConnector($manifest));
        });
    }

    public static function verify(PDO $pdo, array $manifest, array $config): void
    {
        $row = $pdo->query('SELECT current_database() AS database, current_user AS username, inet_server_port() AS port, (rolsuper OR rolcreatedb OR rolcreaterole OR rolbypassrls OR rolreplication) AS privileged FROM pg_roles WHERE rolname=current_user')->fetch(PDO::FETCH_ASSOC);
        if ($row['database'] !== $config['database'] || $row['username'] !== $config['username']
            || (int) $row['port'] !== $manifest['port'] || $row['privileged']) {
            throw new RuntimeException('Architecture test connection identity is unsafe.');
        }
        if ($row['database'] === 'storix_testing') {
            $marker = $pdo->query("SELECT shobj_description(oid,'pg_database') FROM pg_database WHERE datname=current_database()")->fetchColumn();
            if ($marker !== 'pixera-disposable-test:'.$manifest['token']) {
                throw new RuntimeException('Architecture test ownership marker mismatch.');
            }
        }
    }
}
