<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers;

use TinyBlocks\DockerContainer\DisposableContainer;
use TinyBlocks\DockerContainer\EnvironmentVariables;
use TinyBlocks\DockerContainer\ExecutionCompleted;
use TinyBlocks\DockerContainer\InspectableContainer;
use TinyBlocks\DockerContainer\Internal\Client\CommandExecution;
use TinyBlocks\DockerContainer\Internal\Client\LogReadingClient;
use TinyBlocks\DockerContainer\Internal\Client\StrictExecutor;
use TinyBlocks\DockerContainer\Internal\Commands\DockerExecute;
use TinyBlocks\DockerContainer\Internal\Commands\DockerLogs;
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
        private LogReadingClient $client,
        private Address $address,
        private EnvironmentVariables $environmentVariables
    ) {
    }

    public static function from(
        ContainerId $id,
        Name $name,
        LogReadingClient $client,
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

    public function id(): string
    {
        return $this->id->value;
    }

    public function logs(): string
    {
        $execution = $this->client->readLogs(id: $this->id);

        return CommandExecution::from(command: DockerLogs::from(id: $this->id), execution: $execution)
            ->successful()
            ->output();
    }

    public function name(): string
    {
        return $this->name->value;
    }

    public function stop(Duration $gracePeriod): ExecutionCompleted
    {
        return $this->client->executeWithTimeout(command: DockerStop::from(id: $this->id, gracePeriod: $gracePeriod));
    }

    public function watch(): ContainerWatch
    {
        return StartupWatch::begin(id: $this->id, client: $this->client, container: $this);
    }

    public function remove(): void
    {
        new StrictExecutor(client: $this->client)->executeToleratingAbsence(command: DockerRemove::from(id: $this->id));
        $this->client->execute(command: new DockerNetworkPrune());
    }

    public function address(): Address
    {
        return $this->address;
    }

    public function isHealthy(): bool
    {
        return new ContainerInspector(client: $this->client)->find(id: $this->id)?->isHealthy() === true;
    }

    public function isRunning(): bool
    {
        return new ContainerInspector(client: $this->client)->find(id: $this->id)?->status()->isRunning() === true;
    }

    public function mappedPorts(): MappedPorts
    {
        return $this->address->ports();
    }

    public function stopOnShutdown(): void
    {
        register_shutdown_function(new UnattendedRemoval(container: $this)->remove(...));
    }

    public function executeAfterStarted(array $commands): ExecutionCompleted
    {
        return $this->client->execute(command: DockerExecute::from(name: $this->name, commands: $commands));
    }

    public function environmentVariables(): EnvironmentVariables
    {
        return $this->environmentVariables;
    }
}
