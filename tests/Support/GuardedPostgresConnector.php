<?php

namespace Tests\Support;

use Illuminate\Database\Connectors\PostgresConnector;
use PDO;

final class GuardedPostgresConnector extends PostgresConnector
{
    /**
     * @param  array<string, string>  $expected
     */
    public function __construct(
        private array $expected,
    ) {}

    /**
     * @param  array<string, mixed>  $config
     */
    public function connect(array $config): PDO
    {
        PostgresTestEnvironment::assertConnection($config, $this->expected);
        $pdo = parent::connect($config);
        PostgresTestEnvironment::verifyServer($pdo, $this->expected);

        return $pdo;
    }
}
