<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers;

use Throwable;
use TinyBlocks\DockerContainer\ContainerStarted;
use TinyBlocks\DockerContainer\Internal\Client\LogReadingClient;
use TinyBlocks\DockerContainer\Internal\Containers\Definitions\ContainerDefinition;

final readonly class ContainerStartup
{
    public function __construct(
        private ContainerWaits $waits,
        private LogReadingClient $client,
        private ContainerDefinition $definition
    ) {
    }

    public function start(array $commands): Started
    {
        $this->waitBeforeRun();
        $id = $this->launch(commands: $commands);

        try {
            $containerStarted = $this->handOver(id: $id);
            $this->waitUntilReady(containerStarted: $containerStarted);

            return $containerStarted;
        } catch (Throwable $failure) {
            new LeftoverContainers(client: $this->client)->remove(id: $id);

            throw $failure;
        }
    }

    public function launch(array $commands): ContainerId
    {
        return new ContainerLauncher(client: $this->client)->start(commands: $commands, definition: $this->definition);
    }

    public function handOver(ContainerId $id): Started
    {
        $containerStarted = new ContainerLookup(client: $this->client)->byId(id: $id, name: $this->definition->name);
        $this->waits->waitAfterStarted(containerStarted: $containerStarted);

        return $containerStarted;
    }

    public function waitBeforeRun(): void
    {
        $this->waits->waitBeforeRun();
    }

    public function waitUntilReady(ContainerStarted $containerStarted): void
    {
        $this->waits->waitUntilReady(containerStarted: $containerStarted);
    }
}
