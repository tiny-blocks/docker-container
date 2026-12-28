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

    public function stop(Duration $gracePeriod): ExecutionCompleted
    {
        return $this->containerStarted->stop(gracePeriod: $gracePeriod);
    }

    public function getId(): string
    {
        return $this->containerStarted->getId();
    }

    public function remove(): void
    {
        $this->containerStarted->remove();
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

    public function getAddress(): Address
    {
        return $this->containerStarted->getAddress();
    }

    public function getJdbcUrl(array $options = self::DEFAULT_JDBC_OPTIONS): string
    {
        return $this->jdbcUrl->toString(options: $options);
    }

    public function getMappedPorts(): MappedPorts
    {
        return $this->containerStarted->getMappedPorts();
    }

    public function stopOnShutdown(): void
    {
        $this->containerStarted->stopOnShutdown();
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
