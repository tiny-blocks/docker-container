<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers\Drivers\MySQL;

use TinyBlocks\DockerContainer\Address;
use TinyBlocks\DockerContainer\DisposableContainer;
use TinyBlocks\DockerContainer\EnvironmentVariables;
use TinyBlocks\DockerContainer\ExecutionCompleted;
use TinyBlocks\DockerContainer\InspectableContainer;
use TinyBlocks\DockerContainer\MappedPorts;
use TinyBlocks\DockerContainer\MySQL\MySQLContainerStarted;
use TinyBlocks\Time\Duration;

final readonly class MySQLStarted implements DisposableContainer, InspectableContainer, MySQLContainerStarted
{
    private function __construct(
        private JdbcUrl $jdbcUrl,
        private InspectableContainer&DisposableContainer $containerStarted
    ) {
    }

    public static function from(
        JdbcUrl $jdbcUrl,
        InspectableContainer&DisposableContainer $containerStarted
    ): MySQLStarted {
        return new MySQLStarted(jdbcUrl: $jdbcUrl, containerStarted: $containerStarted);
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

    public function remove(): void
    {
        $this->containerStarted->remove();
    }

    public function address(): Address
    {
        return $this->containerStarted->address();
    }

    public function jdbcUrl(array $options = self::DEFAULT_JDBC_OPTIONS): string
    {
        return $this->jdbcUrl->toString(options: $options);
    }

    public function isHealthy(): bool
    {
        return $this->containerStarted->isHealthy();
    }

    public function isRunning(): bool
    {
        return $this->containerStarted->isRunning();
    }

    public function mappedPorts(): MappedPorts
    {
        return $this->containerStarted->mappedPorts();
    }

    public function stopOnShutdown(): void
    {
        $this->containerStarted->stopOnShutdown();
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
