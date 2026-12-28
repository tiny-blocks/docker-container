<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers\Drivers\MySQL;

use TinyBlocks\DockerContainer\Address;
use TinyBlocks\DockerContainer\EnvironmentVariables;
use TinyBlocks\DockerContainer\ExecutionCompleted;
use TinyBlocks\DockerContainer\InspectableContainer;
use TinyBlocks\DockerContainer\MappedPorts;
use TinyBlocks\DockerContainer\MySQL\MySQLContainerStarted;
use TinyBlocks\DockerContainer\SharedContainer;
use TinyBlocks\Time\Duration;

final readonly class MySQLShared implements SharedContainer, InspectableContainer, MySQLContainerStarted
{
    private function __construct(
        private JdbcUrl $jdbcUrl,
        private InspectableContainer&SharedContainer $containerStarted
    ) {
    }

    public static function from(
        JdbcUrl $jdbcUrl,
        InspectableContainer&SharedContainer $containerStarted
    ): MySQLShared {
        return new MySQLShared(jdbcUrl: $jdbcUrl, containerStarted: $containerStarted);
    }

    public function stop(Duration $gracePeriod): ExecutionCompleted
    {
        return $this->containerStarted->stop(gracePeriod: $gracePeriod);
    }

    public function getId(): string
    {
        return $this->containerStarted->getId();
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
        return $this->containerStarted->wasReused();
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

    public function executeAfterStarted(array $commands): ExecutionCompleted
    {
        return $this->containerStarted->executeAfterStarted(commands: $commands);
    }

    public function getEnvironmentVariables(): EnvironmentVariables
    {
        return $this->containerStarted->getEnvironmentVariables();
    }
}
