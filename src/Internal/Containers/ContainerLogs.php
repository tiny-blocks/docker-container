<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers;

use TinyBlocks\DockerContainer\DockerClient;
use TinyBlocks\DockerContainer\ExecutionCompleted;
use TinyBlocks\DockerContainer\Internal\Client\CommandExecution;
use TinyBlocks\DockerContainer\Internal\Client\CommandStream;
use TinyBlocks\DockerContainer\Internal\Client\LogReadingClient;
use TinyBlocks\DockerContainer\Internal\Client\RequestedStream;
use TinyBlocks\DockerContainer\Internal\Commands\DockerCommandWithin;
use TinyBlocks\DockerContainer\Internal\Commands\DockerLogs;
use TinyBlocks\Time\Duration;

final readonly class ContainerLogs
{
    private function __construct(private ContainerId $id, private DockerClient $client)
    {
    }

    public static function from(ContainerId $id, DockerClient $client): ContainerLogs
    {
        return new ContainerLogs(id: $id, client: $client);
    }

    public function read(): string
    {
        return CommandExecution::from(command: DockerLogs::from(id: $this->id), execution: $this->written())
            ->successful()
            ->getOutput();
    }

    public function follow(): CommandStream
    {
        return $this->client instanceof LogReadingClient
            ? $this->client->followLogs(id: $this->id)
            : new RequestedStream(client: $this->client, command: DockerLogs::from(id: $this->id));
    }

    public function written(): ExecutionCompleted
    {
        return $this->client instanceof LogReadingClient
            ? $this->client->readLogs(id: $this->id)
            : $this->client->execute(command: DockerLogs::from(id: $this->id));
    }

    public function writtenWithin(Duration $timeout): ExecutionCompleted
    {
        $command = DockerCommandWithin::from(command: DockerLogs::from(id: $this->id), timeout: $timeout);

        return $this->client instanceof LogReadingClient
            ? $this->client->readLogsWithTimeout(id: $this->id, timeout: $timeout)
            : $this->client->executeWithTimeout(command: $command);
    }
}
