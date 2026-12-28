<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Client;

use TinyBlocks\DockerContainer\DockerCommand;
use TinyBlocks\DockerContainer\DockerCommandWithTimeout;
use TinyBlocks\DockerContainer\ExecutionCompleted;
use TinyBlocks\DockerContainer\Internal\Commands\DockerCommandWithin;
use TinyBlocks\DockerContainer\Internal\Containers\ContainerId;
use TinyBlocks\Time\Duration;

final readonly class TimeBoundClient implements LogReadingClient
{
    public function __construct(private LogReadingClient $client, private Duration $timeout)
    {
    }

    public function execute(DockerCommand $command): ExecutionCompleted
    {
        return $this->client->executeWithTimeout(
            command: DockerCommandWithin::from(command: $command, timeout: $this->timeout)
        );
    }

    public function readLogs(ContainerId $id): ExecutionCompleted
    {
        return $this->client->readLogsWithTimeout(id: $id, timeout: $this->timeout);
    }

    public function followLogs(ContainerId $id): CommandStream
    {
        return $this->client->followLogs(id: $id);
    }

    public function readLastLogs(ContainerId $id): ExecutionCompleted
    {
        return $this->client->readLastLogsWithTimeout(id: $id, timeout: $this->timeout);
    }

    public function executeWithTimeout(DockerCommandWithTimeout $command): ExecutionCompleted
    {
        return $this->client->executeWithTimeout(command: $command);
    }

    public function readLogsWithTimeout(ContainerId $id, Duration $timeout): ExecutionCompleted
    {
        return $this->client->readLogsWithTimeout(id: $id, timeout: $timeout);
    }

    public function readLastLogsWithTimeout(ContainerId $id, Duration $timeout): ExecutionCompleted
    {
        return $this->client->readLastLogsWithTimeout(id: $id, timeout: $timeout);
    }
}
