<?php

namespace Tests\Support;

use Illuminate\Database\Connectors\PostgresConnector;
use PDO;
use RuntimeException;

final class TenancyGuardedPostgresConnector extends PostgresConnector
{
    public function __construct(private array $manifest) {}

    public function connect(array $config): PDO
    {
        $central = ($config['database'] ?? null) === 'storix_testing' && ($config['username'] ?? null) === 'pixera_central_runtime';
        $tenant = preg_match('/\Apixera_tenant_([a-f0-9]{32})\z/', $config['database'] ?? '', $match)
            && ($config['username'] ?? null) === 'pixera_tr_'.$match[1];
        if ((! $central && ! $tenant) || ($config['host'] ?? null) !== '127.0.0.1' || (int) ($config['port'] ?? 0) !== $this->manifest['port']
            || ! empty($config['url']) || ! empty($config['options']) || ! empty($config['read']) || ! empty($config['write'])
            || ($config['search_path'] ?? null) !== 'public') {
            throw new RuntimeException('Architecture test connection redirection rejected.');
        }
        $pdo = parent::connect($config);
        TenancyPostgresEnvironment::verify($pdo, $this->manifest, $config);

        return $pdo;
    }
}
