<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Client;

use TinyBlocks\DockerContainer\DockerCommand;
use TinyBlocks\DockerContainer\DockerCommandWithTimeout;
use TinyBlocks\DockerContainer\ExecutionCompleted;
use TinyBlocks\DockerContainer\Internal\Commands\DockerCommandWithin;
use TinyBlocks\DockerContainer\Internal\Containers\ContainerId;
use TinyBlocks\DockerContainer\Internal\Waits\TimedCheck;
use TinyBlocks\Time\Duration;

final readonly class DeadlineClient implements LogReadingClient
{
    public function __construct(private LogReadingClient $client)
    {
    }

    public function execute(DockerCommand $command): ExecutionCompleted
    {
        return TimedCheck::bind(client: $this->client)->execute(command: $command);
    }

    public function readLogs(ContainerId $id): ExecutionCompleted
    {
        return TimedCheck::bind(client: $this->client)->readLogs(id: $id);
    }

    public function followLogs(ContainerId $id): CommandStream
    {
        return $this->client->followLogs(id: $id);
    }

    public function readLastLogs(ContainerId $id): ExecutionCompleted
    {
        return $this->client->readLastLogs(id: $id);
    }

    public function executeWithTimeout(DockerCommandWithTimeout $command): ExecutionCompleted
    {
        $timeout = TimedCheck::limit(timeout: $command->timeout());

        return $this->client->executeWithTimeout(
            command: DockerCommandWithin::from(command: $command, timeout: $timeout)
        );
    }

    public function readLogsWithTimeout(ContainerId $id, Duration $timeout): ExecutionCompleted
    {
        return $this->client->readLogsWithTimeout(id: $id, timeout: TimedCheck::limit(timeout: $timeout));
    }

    public function readLastLogsWithTimeout(ContainerId $id, Duration $timeout): ExecutionCompleted
    {
        return $this->client->readLastLogsWithTimeout(id: $id, timeout: $timeout);
    }
}
