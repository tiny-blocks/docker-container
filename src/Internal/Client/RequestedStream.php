<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Client;

use TinyBlocks\DockerContainer\DockerClient;
use TinyBlocks\DockerContainer\DockerCommand;
use TinyBlocks\DockerContainer\ExecutionCompleted;

final readonly class RequestedStream implements CommandStream
{
    public function __construct(private DockerClient $client, private DockerCommand $command)
    {
    }

    public function close(): void
    {
    }

    public function isOpen(): bool
    {
        return false;
    }

    public function complete(): ExecutionCompleted
    {
        return $this->client->execute(command: $this->command);
    }
}
