<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers;

use TinyBlocks\DockerContainer\DockerClient;
use TinyBlocks\DockerContainer\Exceptions\ContainerExitUnsuccessful;
use TinyBlocks\DockerContainer\Exceptions\ContainerWaitTimeout;
use TinyBlocks\DockerContainer\Exceptions\DockerCommandExecutionFailed;
use TinyBlocks\DockerContainer\ExecutionCompleted;
use TinyBlocks\DockerContainer\Internal\Commands\DockerStartAttached;
use TinyBlocks\Time\Duration;

final readonly class OneShotAttempt
{
    public function __construct(private Name $name, private DockerClient $client, private Duration $timeout)
    {
    }

    public function run(ContainerId $id, StartAttempts $attempts): ?ExecutionCompleted
    {
        try {
            $execution = $this->client->executeWithTimeout(
                command: DockerStartAttached::from(id: $id, timeout: $this->timeout)
            );

            if ($execution->isSuccessful()) {
                return $execution;
            }

            if (
                $attempts->areLeft()
                && new ContainerInspector(client: $this->client)->statusOf(id: $id)->wasNeverStarted()
            ) {
                return null;
            }

            throw new ContainerExitUnsuccessful(name: $this->name->value, output: $execution->getOutput());
        } catch (DockerCommandExecutionFailed $failure) {
            throw ContainerWaitTimeout::forExit(name: $this->name->value, timeout: $this->timeout)
                ->causedBy(cause: $failure);
        } finally {
            new LeftoverContainers(client: $this->client)->remove(id: $id);
        }
    }
}
