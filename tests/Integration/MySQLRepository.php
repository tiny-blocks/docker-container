<?php

declare(strict_types=1);

namespace Test\TinyBlocks\DockerContainer\Integration;

use PDO;
use TinyBlocks\DockerContainer\ContainerStarted;

final readonly class MySQLRepository
{
    private function __construct(private PDO $connection)
    {
    }

    public static function connectFrom(ContainerStarted $container): MySQLRepository
    {
        $address = $container->address();
        $environmentVariables = $container->environmentVariables();

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s',
            $address->hostname(),
            $address->ports()->firstExposedPort(),
            $environmentVariables->valueBy(key: 'MYSQL_DATABASE')
        );

        $connection = new PDO(
            $dsn,
            $environmentVariables->valueBy(key: 'MYSQL_USER'),
            $environmentVariables->valueBy(key: 'MYSQL_PASSWORD')
        );

        return new MySQLRepository(connection: $connection);
    }

    public function allRecordsFrom(string $table): array
    {
        return $this->connection
            ->query(sprintf('SELECT * FROM %s', $table))
            ->fetchAll(PDO::FETCH_ASSOC);
    }
}
