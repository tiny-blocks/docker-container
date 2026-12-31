<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers\Drivers\Flyway;

use TinyBlocks\DockerContainer\DockerClient;
use TinyBlocks\DockerContainer\ExecutionCompleted;
use TinyBlocks\DockerContainer\Internal\Client\Execution;
use TinyBlocks\DockerContainer\Internal\Containers\Definitions\ContainerDefinition;
use TinyBlocks\Time\Duration;

final readonly class SchemasMigration
{
    public function __construct(
        private DockerClient $client,
        private Duration $timeout,
        private FlywaySettings $settings,
        private ContainerDefinition $definition
    ) {
    }

    public function run(FlywaySchemas $schemas): ExecutionCompleted
    {
        $source = $this->settings->runSource();
        $others = $schemas->others();
        $definition = $this->settings->applyWith(source: $source, definition: $this->definition);

        if (is_null($source) || $others->isEmpty() || !$this->settings->ignoreTheSchema()) {
            return $schemas->cleanAndMigrate(client: $this->client, timeout: $this->timeout, definition: $definition);
        }

        $first = $schemas
            ->first()
            ->cleanAndMigrate(client: $this->client, timeout: $this->timeout, definition: $definition);
        $copy = $source
            ->copyOf(schema: $schemas->first()->toString(), history: $this->settings->historyTable())
            ->to(
                client: $this->client,
                timeout: $others->timeoutFor(timeout: $this->timeout),
                schemas: $others->toArray()
            );

        return $copy->isSuccessful()
            ? $first
            : Execution::joined(
                first: $first,
                last: $others->cleanAndMigrate(
                    client: $this->client,
                    timeout: $this->timeout,
                    definition: $definition
                )
            );
    }
}
