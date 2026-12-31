<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers\Drivers\Flyway;

use TinyBlocks\DockerContainer\DockerClient;
use TinyBlocks\DockerContainer\Exceptions\SchemaListEmpty;
use TinyBlocks\DockerContainer\ExecutionCompleted;
use TinyBlocks\DockerContainer\Internal\Containers\Definitions\ContainerDefinition;
use TinyBlocks\DockerContainer\Internal\Containers\OneShotContainer;
use TinyBlocks\Time\Duration;

final readonly class FlywaySchemas
{
    private const string SHELL = 'sh';
    private const string CLEAN_AND_MIGRATE_EACH = 'set -e; for schema in "$@";'
        . ' do FLYWAY_SCHEMAS="$schema" flyway clean migrate; done';

    private function __construct(private array $schemas)
    {
    }

    public static function from(array $schemas): FlywaySchemas
    {
        if (empty($schemas)) {
            throw new SchemaListEmpty();
        }

        return new FlywaySchemas(schemas: $schemas);
    }

    public function first(): FlywaySchemas
    {
        return new FlywaySchemas(schemas: array_slice($this->schemas, 0, 1));
    }

    public function others(): FlywaySchemas
    {
        return new FlywaySchemas(schemas: array_diff(array_unique($this->schemas), $this->first()->schemas));
    }

    public function isEmpty(): bool
    {
        return $this->schemas === [];
    }

    public function toArray(): array
    {
        return $this->schemas;
    }

    public function toString(): string
    {
        return implode(', ', $this->schemas);
    }

    public function timeoutFor(Duration $timeout): Duration
    {
        return Duration::fromSeconds(seconds: ($timeout->toSeconds() * count($this->schemas)));
    }

    public function cleanAndMigrate(
        DockerClient $client,
        Duration $timeout,
        ContainerDefinition $definition
    ): ExecutionCompleted {
        return new OneShotContainer(client: $client)->run(
            timeout: $this->timeoutFor(timeout: $timeout),
            commands: ['-c', self::CLEAN_AND_MIGRATE_EACH, self::SHELL, ...$this->schemas],
            definition: $definition
                ->withEntrypoint(executable: self::SHELL)
                ->withEnvironmentVariable(key: 'FLYWAY_CLEAN_DISABLED', value: 'false')
        );
    }
}
