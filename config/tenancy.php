<?php

return [
    'enabled' => (bool) env('PIXERA_TENANCY_ENABLED', false),
    'schema_version' => (int) env('PIXERA_TENANT_SCHEMA_VERSION', 1),
    'tools' => [
        'pg_dump' => env('PIXERA_PG_DUMP', '/opt/homebrew/bin/pg_dump'),
        'pg_restore' => env('PIXERA_PG_RESTORE', '/opt/homebrew/bin/pg_restore'),
    ],
    'operations_file' => env('PIXERA_TENANT_OPERATIONS_FILE'),
    'central_connection' => env('DB_CONNECTION', 'sqlite'),
    'secret_root' => env('PIXERA_TENANT_SECRET_ROOT', storage_path('app/private/tenancy-secrets')),
    'shared_runtime_vault' => (bool) env('PIXERA_SHARED_RUNTIME_VAULT', false),
    'operational_secret_root' => env('PIXERA_OPERATIONAL_SECRET_ROOT'),
    'backup_root' => env('PIXERA_TENANT_BACKUP_ROOT', storage_path('app/private/tenant-backups')),
    'provisioning' => [
        'enabled' => (bool) env('PIXERA_PROVISIONING_WORKER', false),
        'provisioner_reference' => env('PIXERA_PROVISIONER_SECRET_REFERENCE'),
        'migrator_reference' => env('PIXERA_MIGRATOR_SECRET_REFERENCE'),
        'backup_reference' => env('PIXERA_BACKUP_SECRET_REFERENCE'),
    ],
    'placement' => [
        'local' => ['host' => '127.0.0.1', 'port' => 5432, 'sslmode' => 'prefer'],
    ],
];
