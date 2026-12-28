<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers;

use TinyBlocks\DockerContainer\Address;
use TinyBlocks\DockerContainer\EnvironmentVariables;
use TinyBlocks\DockerContainer\ExecutionCompleted;
use TinyBlocks\DockerContainer\InspectableContainer;
use TinyBlocks\DockerContainer\MappedPorts;
use TinyBlocks\DockerContainer\SharedContainer;
use TinyBlocks\Time\Duration;

final readonly class Shared implements InspectableContainer, SharedContainer, WatchableContainer
{
    private function __construct(private Origin $origin, private Started $containerStarted)
    {
    }

    public static function reused(Started $containerStarted): Shared
    {
        return new Shared(origin: Origin::REUSED, containerStarted: $containerStarted);
    }

    public static function created(Started $containerStarted): Shared
    {
        return new Shared(origin: Origin::CREATED, containerStarted: $containerStarted);
    }

    public function stop(Duration $gracePeriod): ExecutionCompleted
    {
        return $this->containerStarted->stop(gracePeriod: $gracePeriod);
    }

    public function getId(): string
    {
        return $this->containerStarted->getId();
    }

    public function watch(): ContainerWatch
    {
        return $this->containerStarted->watch();
    }

    public function getLogs(): string
    {
        return $this->containerStarted->getLogs();
    }

    public function getName(): string
    {
        return $this->containerStarted->getName();
    }

    public function isHealthy(): bool
    {
        return $this->containerStarted->isHealthy();
    }

    public function isRunning(): bool
    {
        return $this->containerStarted->isRunning();
    }

    public function wasReused(): bool
    {
        return $this->origin->isReused();
    }

    public function getAddress(): Address
    {
        return $this->containerStarted->getAddress();
    }

    public function getMappedPorts(): MappedPorts
    {
        return $this->containerStarted->getMappedPorts();
    }

    public function executeAfterStarted(array $commands): ExecutionCompleted
    {
        return $this->containerStarted->executeAfterStarted(commands: $commands);
    }

    public function getEnvironmentVariables(): EnvironmentVariables
    {
        return $this->containerStarted->getEnvironmentVariables();
    }
}
