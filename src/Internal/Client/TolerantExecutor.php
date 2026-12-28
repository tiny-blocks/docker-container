<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Client;

use TinyBlocks\DockerContainer\DockerClient;
use TinyBlocks\DockerContainer\DockerCommand;
use TinyBlocks\DockerContainer\DockerCommandWithTimeout;
use TinyBlocks\DockerContainer\Exceptions\DockerCommandExecutionFailed;
use TinyBlocks\DockerContainer\ExecutionCompleted;

final readonly class TolerantExecutor
{
    public function __construct(private DockerClient $client)
    {
    }

    public function execute(DockerCommand $command): ExecutionCompleted
    {
        try {
            return $this->client->execute(command: $command);
        } catch (DockerCommandExecutionFailed $failure) {
            return Execution::neverCompleted(failure: $failure);
        }
    }

    public function executeWithTimeout(DockerCommandWithTimeout $command): ExecutionCompleted
    {
        try {
            return $this->client->executeWithTimeout(command: $command);
        } catch (DockerCommandExecutionFailed $failure) {
            return Execution::neverCompleted(failure: $failure);
        }
    }
}
