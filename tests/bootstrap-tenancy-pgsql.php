<?php

use Tests\Support\TenancyPostgresEnvironment;

require dirname(__DIR__).'/vendor/autoload.php';

try {
    $manifest = TenancyPostgresEnvironment::load();
    foreach (['PGOPTIONS', 'PGSERVICE', 'PGSERVICEFILE', 'APP_CONFIG_CACHE'] as $key) {
        putenv($key);
        unset($_ENV[$key], $_SERVER[$key]);
    }
    $settings = ['APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_KEY' => $manifest['app_key'],
        'DB_CONNECTION' => 'central', 'DB_URL' => '', 'DB_HOST' => $manifest['host'], 'DB_PORT' => (string) $manifest['port'],
        'DB_DATABASE' => $manifest['database'], 'DB_USERNAME' => $manifest['username'], 'DB_PASSWORD' => $manifest['password'],
        'DB_SSLMODE' => 'disable', 'PIXERA_TENANCY_ENABLED' => 'true', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array',
        'QUEUE_CONNECTION' => 'database', 'DB_QUEUE_CONNECTION' => 'central', 'MAIL_MAILER' => 'array', 'BROADCAST_CONNECTION' => 'null', 'BCRYPT_ROUNDS' => '4'];
    foreach ($settings as $key => $value) {
        putenv($key.'='.$value);
        $_ENV[$key] = $_SERVER[$key] = $value;
    }
    $pdo = new PDO('pgsql:host=127.0.0.1;port='.$manifest['port'].';dbname=storix_testing;sslmode=disable', $manifest['username'], $manifest['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    TenancyPostgresEnvironment::verify($pdo, $manifest, ['database' => 'storix_testing', 'username' => $manifest['username']]);
    unset($pdo);
    define('PIXERA_TENANCY_PG_TESTING', true);
} catch (Throwable) {
    fwrite(STDERR, "Isolated tenancy PostgreSQL preflight failed; no tests started.\n");
    exit(1);
}
