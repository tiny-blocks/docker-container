<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers;

use TinyBlocks\DockerContainer\DisposableContainer;
use TinyBlocks\DockerContainer\DockerClient;
use TinyBlocks\DockerContainer\EnvironmentVariables;
use TinyBlocks\DockerContainer\ExecutionCompleted;
use TinyBlocks\DockerContainer\InspectableContainer;
use TinyBlocks\DockerContainer\Internal\Commands\DockerExecute;
use TinyBlocks\DockerContainer\Internal\Commands\DockerInspect;
use TinyBlocks\DockerContainer\Internal\Commands\DockerNetworkPrune;
use TinyBlocks\DockerContainer\Internal\Commands\DockerRemove;
use TinyBlocks\DockerContainer\Internal\Commands\DockerStop;
use TinyBlocks\DockerContainer\Internal\Containers\Address\Address;
use TinyBlocks\DockerContainer\MappedPorts;
use TinyBlocks\Time\Duration;

final readonly class Started implements DisposableContainer, InspectableContainer, WatchableContainer
{
    private function __construct(
        private ContainerId $id,
        private Name $name,
        private DockerClient $client,
        private Address $address,
        private EnvironmentVariables $environmentVariables
    ) {
    }

    public static function from(
        ContainerId $id,
        Name $name,
        DockerClient $client,
        ContainerInspection $inspection
    ): Started {
        return new Started(
            id: $id,
            name: $name,
            client: $client,
            address: $inspection->toAddress(),
            environmentVariables: $inspection->toEnvironmentVariables()
        );
    }

    public function stop(Duration $gracePeriod): ExecutionCompleted
    {
        return $this->client->executeWithTimeout(command: DockerStop::from(id: $this->id, gracePeriod: $gracePeriod));
    }

    public function getId(): string
    {
        return $this->id->value;
    }

    public function watch(): ContainerWatch
    {
        return StartupWatch::begin(id: $this->id, name: $this->name, client: $this->client);
    }

    public function remove(): void
    {
        $this->client->execute(command: DockerRemove::from(id: $this->id));
        $this->client->execute(command: DockerNetworkPrune::from(run: Run::current()));
    }

    public function getLogs(): string
    {
        return ContainerLogs::from(id: $this->id, client: $this->client)->read();
    }

    public function getName(): string
    {
        return $this->name->value;
    }

    public function isHealthy(): bool
    {
        $command = DockerInspect::from(id: $this->id);

        return new ContainerInspector(client: $this->client)->inspect(command: $command)?->isHealthy() === true;
    }

    public function isRunning(): bool
    {
        return new ContainerInspector(client: $this->client)
            ->statusOf(command: DockerInspect::from(id: $this->id))
            ->isRunning();
    }

    public function getAddress(): Address
    {
        return $this->address;
    }

    public function getMappedPorts(): MappedPorts
    {
        return $this->address->getPorts();
    }

    public function stopOnShutdown(): void
    {
        register_shutdown_function($this->remove(...));
    }

    public function executeAfterStarted(array $commands): ExecutionCompleted
    {
        return $this->client->execute(command: DockerExecute::from(name: $this->name, commands: $commands));
    }

    public function getEnvironmentVariables(): EnvironmentVariables
    {
        return $this->environmentVariables;
    }
}
