<?php

use Tests\Support\PostgresTestEnvironment;

require dirname(__DIR__).'/vendor/autoload.php';

try {
    $settings = PostgresTestEnvironment::load(dirname(__DIR__));
    foreach (['PGOPTIONS', 'PGSERVICE', 'PGSERVICEFILE'] as $name) {
        putenv($name);
        unset($_ENV[$name], $_SERVER[$name]);
    }

    $pdo = new PDO(
        sprintf('pgsql:host=%s;port=%s;dbname=%s;sslmode=%s;connect_timeout=3',
            $settings['host'], $settings['port'], $settings['database'], $settings['sslmode']),
        $settings['username'],
        $settings['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
    PostgresTestEnvironment::verifyServer($pdo, $settings);
    unset($pdo);

    $environment = [
        'APP_ENV' => 'testing',
        'APP_DEBUG' => 'false',
        'APP_KEY' => 'base64:'.base64_encode(str_repeat('t', 32)),
        'DB_CONNECTION' => 'pgsql',
        'DB_URL' => '',
        'DB_HOST' => $settings['host'],
        'DB_PORT' => $settings['port'],
        'DB_DATABASE' => $settings['database'],
        'DB_USERNAME' => $settings['username'],
        'DB_PASSWORD' => $settings['password'],
        'DB_SSLMODE' => $settings['sslmode'],
        'CACHE_STORE' => 'array',
        'SESSION_DRIVER' => 'array',
        'QUEUE_CONNECTION' => 'sync',
        'MAIL_MAILER' => 'array',
        'BROADCAST_CONNECTION' => 'null',
    ];

    foreach ($environment as $name => $value) {
        putenv($name.'='.$value);
        $_ENV[$name] = $_SERVER[$name] = $value;
    }

    define('STORIX_PGSQL_TESTING', true);
} catch (Throwable) {
    fwrite(STDERR, "PostgreSQL test safety preflight failed. Review private test settings and role isolation; no tests were started.\n");
    exit(1);
}
