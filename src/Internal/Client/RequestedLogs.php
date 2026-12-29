<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Client;

use TinyBlocks\DockerContainer\DockerClient;
use TinyBlocks\DockerContainer\DockerCommand;
use TinyBlocks\DockerContainer\DockerCommandWithTimeout;
use TinyBlocks\DockerContainer\ExecutionCompleted;
use TinyBlocks\DockerContainer\Internal\Commands\DockerCommandWithin;
use TinyBlocks\DockerContainer\Internal\Commands\DockerLogs;
use TinyBlocks\DockerContainer\Internal\Containers\ContainerId;
use TinyBlocks\Time\Duration;

final readonly class RequestedLogs implements LogReadingClient
{
    private function __construct(private DockerClient $client)
    {
    }

    public static function from(DockerClient $client): LogReadingClient
    {
        return new DeadlineClient(
            client: $client instanceof LogReadingClient ? $client : new RequestedLogs(client: $client)
        );
    }

    public function execute(DockerCommand $command): ExecutionCompleted
    {
        return $this->client->execute(command: $command);
    }

    public function readLogs(ContainerId $id): ExecutionCompleted
    {
        return $this->client->execute(command: DockerLogs::from(id: $id));
    }

    public function followLogs(ContainerId $id): CommandStream
    {
        return new RequestedStream(client: $this->client, command: DockerLogs::from(id: $id));
    }

    public function readLastLogs(ContainerId $id): ExecutionCompleted
    {
        return $this->readLogs(id: $id);
    }

    public function executeWithTimeout(DockerCommandWithTimeout $command): ExecutionCompleted
    {
        return $this->client->executeWithTimeout(command: $command);
    }

    public function readLogsWithTimeout(ContainerId $id, Duration $timeout): ExecutionCompleted
    {
        $command = DockerCommandWithin::from(command: DockerLogs::from(id: $id), timeout: $timeout);

        return $this->client->executeWithTimeout(command: $command);
    }

    public function readLastLogsWithTimeout(ContainerId $id, Duration $timeout): ExecutionCompleted
    {
        return $this->readLogsWithTimeout(id: $id, timeout: $timeout);
    }
}
