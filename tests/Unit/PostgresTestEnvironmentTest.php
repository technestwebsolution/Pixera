<?php

use Tests\Support\GuardedPostgresConnector;
use Tests\Support\PostgresTestEnvironment;

function approvedPostgresSettings(): array
{
    return [
        'PGSQL_TEST_APPROVED' => 'yes',
        'PGSQL_TEST_HOST' => '127.0.0.1',
        'PGSQL_TEST_PORT' => '5432',
        'PGSQL_TEST_DATABASE' => 'storix_testing',
        'PGSQL_TEST_USERNAME' => 'storix_test_user',
        'PGSQL_TEST_PASSWORD' => 'synthetic-test-password',
        'PGSQL_TEST_SSLMODE' => 'require',
    ];
}

test('an approved PostgreSQL target uses only explicit private settings', function () {
    $settings = PostgresTestEnvironment::validate(approvedPostgresSettings());

    expect($settings['database'])->toBe('storix_testing')
        ->and($settings['username'])->toBe('storix_test_user')
        ->and($settings['driver'])->toBe('pgsql');
});

test('incomplete private PostgreSQL settings fail closed', function (string $key) {
    $settings = approvedPostgresSettings();
    unset($settings[$key]);

    expect(fn () => PostgresTestEnvironment::validate($settings))->toThrow(RuntimeException::class);
})->with(array_map(fn (string $key): array => [$key], array_keys(approvedPostgresSettings())));

test('missing private configuration never falls back to application environment values', function () {
    expect(fn () => PostgresTestEnvironment::load(__DIR__.'/nonexistent-private-settings'))->toThrow(RuntimeException::class);
});

test('missing server identity fails closed', function () {
    $expected = PostgresTestEnvironment::validate(approvedPostgresSettings());

    expect(fn () => PostgresTestEnvironment::assertIdentity([], $expected))->toThrow(RuntimeException::class);
});

test('unapproved PostgreSQL targets fail closed', function (string $key, string $value) {
    $settings = approvedPostgresSettings();
    $settings[$key] = $value;

    expect(fn () => PostgresTestEnvironment::validate($settings))->toThrow(RuntimeException::class);
})->with([
    ['PGSQL_TEST_APPROVED', 'no'],
    ['PGSQL_TEST_DATABASE', 'storix'],
    ['PGSQL_TEST_USERNAME', 'postgres'],
    ['PGSQL_TEST_HOST', 'production.example'],
    ['PGSQL_TEST_PORT', '5432;dbname=storix'],
    ['PGSQL_TEST_SSLMODE', 'prefer'],
]);

test('effective connection redirection is rejected', function (string $key, mixed $value) {
    $expected = PostgresTestEnvironment::validate(approvedPostgresSettings());
    $actual = array_merge($expected, [$key => $value]);

    expect(fn () => PostgresTestEnvironment::assertConnection($actual, $expected))->toThrow(RuntimeException::class);
})->with([
    ['database', 'storix'],
    ['username', 'postgres'],
    ['host', 'production.example'],
    ['url', 'pgsql://unapproved'],
    ['search_path', 'production'],
    ['read', ['host' => 'production.example']],
    ['options', [PDO::ATTR_PERSISTENT => true]],
    ['connect_via_database', 'storix'],
    ['connect_via_port', '5433'],
    ['server_options', ['role' => 'postgres']],
    ['connect_via_database', null],
    ['connect_via_port', null],
    ['server_options', []],
]);

test('an unchanged effective PostgreSQL connection is accepted', function () {
    $expected = PostgresTestEnvironment::validate(approvedPostgresSettings());

    expect(fn () => PostgresTestEnvironment::assertConnection($expected, $expected))->not->toThrow(Throwable::class);
});

test('a restricted owner of only the test database is accepted', function () {
    $expected = PostgresTestEnvironment::validate(approvedPostgresSettings());

    expect(fn () => PostgresTestEnvironment::assertIdentity([
        'database' => 'storix_testing',
        'username' => 'storix_test_user',
        'session_username' => 'storix_test_user',
        'privileged' => 0,
        'owns_database' => 1,
        'other_owned_databases' => 0,
        'memberships' => 0,
        'other_databases' => 0,
    ], $expected))->not->toThrow(Throwable::class);
});

test('unsafe server identities are rejected before refresh', function (string $key, mixed $value) {
    $expected = PostgresTestEnvironment::validate(approvedPostgresSettings());
    $identity = [
        'database' => 'storix_testing',
        'username' => 'storix_test_user',
        'session_username' => 'storix_test_user',
        'privileged' => 0,
        'owns_database' => 1,
        'other_owned_databases' => 0,
        'memberships' => 0,
        'other_databases' => 0,
    ];
    $identity[$key] = $value;

    expect(fn () => PostgresTestEnvironment::assertIdentity($identity, $expected))->toThrow(RuntimeException::class);
})->with([
    ['database', 'storix'],
    ['username', 'postgres'],
    ['session_username', 'postgres'],
    ['privileged', 1],
    ['owns_database', 0],
    ['other_owned_databases', 1],
    ['memberships', 1],
    ['other_databases', 1],
]);

test('ownership of an inaccessible database is rejected even without other CONNECT privileges', function () {
    $expected = PostgresTestEnvironment::validate(approvedPostgresSettings());

    expect(fn () => PostgresTestEnvironment::assertIdentity([
        'database' => 'storix_testing',
        'username' => 'storix_test_user',
        'session_username' => 'storix_test_user',
        'privileged' => 0,
        'owns_database' => 1,
        'other_owned_databases' => 1,
        'memberships' => 0,
        'other_databases' => 0,
    ], $expected))->toThrow(RuntimeException::class);
});

test('late PostgreSQL connector overrides are rejected before PDO can connect', function (string $key, mixed $value) {
    $expected = PostgresTestEnvironment::validate(approvedPostgresSettings());
    $connector = new GuardedPostgresConnector($expected);

    expect(fn () => $connector->connect(array_merge($expected, [$key => $value])))
        ->toThrow(RuntimeException::class, 'PostgreSQL connection overrides are prohibited in tests.');
})->with([
    ['connect_via_database', 'storix'],
    ['connect_via_port', '5433'],
    ['server_options', ['role' => 'postgres']],
]);
