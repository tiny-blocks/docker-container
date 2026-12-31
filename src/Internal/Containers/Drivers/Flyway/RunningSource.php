<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers\Drivers\Flyway;

use TinyBlocks\DockerContainer\Internal\Containers\Drivers\MySQL\SchemaCopy;
use TinyBlocks\DockerContainer\Internal\Containers\Name;
use TinyBlocks\DockerContainer\MySQL\MySQLContainerStarted;

final readonly class RunningSource
{
    public const string HISTORY_TABLE = 'schema_history';

    private const string ROOT_USERNAME = 'root';
    private const int JDBC_URL_SEGMENTS = 4;

    private function __construct(private MySQLContainerStarted $container, private string $rootPassword)
    {
    }

    public static function from(MySQLContainerStarted $container): RunningSource
    {
        return new RunningSource(
            container: $container,
            rootPassword: $container->environmentVariables()->valueBy(key: 'MYSQL_ROOT_PASSWORD')
        );
    }

    public function copyOf(string $schema, string $history): SchemaCopy
    {
        return new SchemaCopy(
            container: Name::from(value: $this->container->name()),
            schema: $schema,
            history: $history,
            rootPassword: $this->rootPassword
        );
    }

    public function toSettings(): array
    {
        $database = array_last(explode('/', $this->container->jdbcUrl(options: []), self::JDBC_URL_SEGMENTS));

        return [
            'FLYWAY_URL'      => $this->container->jdbcUrl(),
            'FLYWAY_USER'     => self::ROOT_USERNAME,
            'FLYWAY_TABLE'    => self::HISTORY_TABLE,
            'FLYWAY_SCHEMAS'  => $database,
            'FLYWAY_PASSWORD' => $this->rootPassword
        ];
    }
}
