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

    public function id(): string
    {
        return $this->containerStarted->id();
    }

    public function logs(): string
    {
        return $this->containerStarted->logs();
    }

    public function name(): string
    {
        return $this->containerStarted->name();
    }

    public function stop(Duration $gracePeriod): ExecutionCompleted
    {
        return $this->containerStarted->stop(gracePeriod: $gracePeriod);
    }

    public function watch(): ContainerWatch
    {
        return $this->containerStarted->watch();
    }

    public function address(): Address
    {
        return $this->containerStarted->address();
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

    public function mappedPorts(): MappedPorts
    {
        return $this->containerStarted->mappedPorts();
    }

    public function executeAfterStarted(array $commands): ExecutionCompleted
    {
        return $this->containerStarted->executeAfterStarted(commands: $commands);
    }

    public function environmentVariables(): EnvironmentVariables
    {
        return $this->containerStarted->environmentVariables();
    }
}
