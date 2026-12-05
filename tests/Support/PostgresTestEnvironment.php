<?php

namespace Tests\Support;

use Dotenv\Dotenv;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use PDO;
use RuntimeException;

final class PostgresTestEnvironment
{
    /**
     * @return array<string, string>
     */
    public static function load(string $root): array
    {
        if (is_file($root.'/bootstrap/cache/config.php') || getenv('APP_CONFIG_CACHE')) {
            throw new RuntimeException('PostgreSQL tests reject cached configuration.');
        }

        if (! is_file($root.'/.env.testing.pgsql')) {
            throw new RuntimeException('Private .env.testing.pgsql configuration is required.');
        }

        return self::validate(Dotenv::createArrayBacked($root, '.env.testing.pgsql')->load());
    }

    /**
     * @param  array<string, string>  $values
     * @return array<string, string>
     */
    public static function validate(array $values): array
    {
        foreach (['APPROVED', 'HOST', 'PORT', 'DATABASE', 'USERNAME', 'PASSWORD', 'SSLMODE'] as $key) {
            if (! isset($values['PGSQL_TEST_'.$key]) || trim($values['PGSQL_TEST_'.$key]) === '') {
                throw new RuntimeException('Explicit PostgreSQL test configuration is incomplete.');
            }
        }

        $pairs = [
            'storix_testing' => 'storix_test_user',
            'storix_testing_richa' => 'storix_test_user_richa',
            'storix_testing_brijesh' => 'storix_test_user_brijesh',
        ];

        if ($values['PGSQL_TEST_APPROVED'] !== 'yes'
            || ($pairs[$values['PGSQL_TEST_DATABASE']] ?? null) !== $values['PGSQL_TEST_USERNAME']
            || ! in_array($values['PGSQL_TEST_HOST'], ['127.0.0.1', '::1'], true)
            || ! ctype_digit($values['PGSQL_TEST_PORT'])
            || (int) $values['PGSQL_TEST_PORT'] < 1
            || (int) $values['PGSQL_TEST_PORT'] > 65535
            || ! in_array($values['PGSQL_TEST_SSLMODE'], ['require', 'disable'], true)) {
            throw new RuntimeException('PostgreSQL test target is not approved or safe.');
        }

        return [
            'driver' => 'pgsql',
            'host' => $values['PGSQL_TEST_HOST'],
            'port' => $values['PGSQL_TEST_PORT'],
            'database' => $values['PGSQL_TEST_DATABASE'],
            'username' => $values['PGSQL_TEST_USERNAME'],
            'password' => $values['PGSQL_TEST_PASSWORD'],
            'sslmode' => $values['PGSQL_TEST_SSLMODE'],
        ];
    }

    /**
     * @param  array<string, mixed>  $actual
     * @param  array<string, string>  $expected
     */
    public static function assertConnection(array $actual, array $expected): void
    {
        foreach (['connect_via_database', 'connect_via_port', 'server_options'] as $key) {
            if (array_key_exists($key, $actual)) {
                throw new RuntimeException('PostgreSQL connection overrides are prohibited in tests.');
            }
        }

        foreach ($expected as $key => $value) {
            if (($actual[$key] ?? null) !== $value) {
                throw new RuntimeException('Effective PostgreSQL connection differs from the approved target.');
            }
        }

        if (! empty($actual['url']) || ($actual['search_path'] ?? 'public') !== 'public'
            || ! empty($actual['options']) || ! empty($actual['read']) || ! empty($actual['write'])) {
            throw new RuntimeException('PostgreSQL connection overrides are prohibited in tests.');
        }
    }

    /**
     * @param  array<string, string>  $expected
     */
    public static function guardApplication(Application $app, array $expected): void
    {
        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app) use ($expected): void {
            self::assertApplicationConfiguration($app, $expected);
            $app['config']->set('database.connections', ['pgsql' => $app['config']->get('database.connections.pgsql')]);
            $app->bind('db.connector.pgsql', fn (): GuardedPostgresConnector => new GuardedPostgresConnector($expected));
        });
    }

    /**
     * @param  array<string, string>  $expected
     */
    public static function assertApplicationConfiguration(Application $app, array $expected): void
    {
        if (! $app->environment('testing') || $app['config']->get('database.default') !== 'pgsql') {
            throw new RuntimeException('PostgreSQL test environment was redirected.');
        }

        self::assertConnection($app['config']->get('database.connections.pgsql', []), $expected);
    }

    /**
     * @param  array<string, string>  $expected
     */
    public static function verifyServer(PDO $pdo, array $expected): void
    {
        $row = $pdo->query(<<<'SQL'
            SELECT current_database() AS database, current_user AS username,
                   session_user AS session_username,
                   (r.rolsuper OR r.rolcreatedb OR r.rolcreaterole OR r.rolreplication OR r.rolbypassrls)::int AS privileged,
                   (d.datdba = r.oid)::int AS owns_database,
                   (SELECT count(*) FROM pg_database
                    WHERE datname <> current_database() AND datdba = r.oid) AS other_owned_databases,
                   (SELECT count(*) FROM pg_auth_members WHERE member = r.oid) AS memberships,
                   (SELECT count(*) FROM pg_database
                    WHERE datallowconn AND datname <> current_database()
                      AND has_database_privilege(current_user, oid, 'CONNECT')) AS other_databases
            FROM pg_roles r JOIN pg_database d ON d.datname = current_database()
            WHERE r.rolname = current_user
            SQL)->fetch(PDO::FETCH_ASSOC);

        self::assertIdentity($row ?: [], $expected);
    }

    /**
     * @param  array<string, mixed>  $identity
     * @param  array<string, string>  $expected
     */
    public static function assertIdentity(array $identity, array $expected): void
    {
        if (($identity['database'] ?? null) !== $expected['database']
            || ($identity['username'] ?? null) !== $expected['username']
            || ($identity['session_username'] ?? null) !== $expected['username']
            || (int) ($identity['privileged'] ?? 1) !== 0
            || (int) ($identity['owns_database'] ?? 0) !== 1
            || (int) ($identity['other_owned_databases'] ?? 1) !== 0
            || (int) ($identity['memberships'] ?? 1) !== 0
            || (int) ($identity['other_databases'] ?? 1) !== 0) {
            throw new RuntimeException('PostgreSQL test database identity or role privileges are unsafe.');
        }
    }
}
