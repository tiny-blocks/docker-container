<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers;

use TinyBlocks\DockerContainer\Exceptions\ContainerStoppedUnexpectedly;
use TinyBlocks\DockerContainer\Exceptions\ContainerWaitTimeout;
use TinyBlocks\DockerContainer\Exceptions\DockerCommandExecutionFailed;
use TinyBlocks\DockerContainer\InspectableContainer;
use TinyBlocks\DockerContainer\Internal\Client\CommandExecution;
use TinyBlocks\DockerContainer\Internal\Client\CommandStream;
use TinyBlocks\DockerContainer\Internal\Client\LogReadingClient;
use TinyBlocks\DockerContainer\Internal\Commands\DockerLastLogs;
use TinyBlocks\Time\Duration;

final readonly class StartupWatch implements ContainerWatch
{
    private function __construct(
        private ContainerId $id,
        private LogReadingClient $client,
        private CommandStream $stream,
        private InspectableContainer $container
    ) {
    }

    public static function begin(
        ContainerId $id,
        LogReadingClient $client,
        InspectableContainer $container
    ): StartupWatch {
        return new StartupWatch(
            id: $id,
            client: $client,
            stream: $client->followLogs(id: $id),
            container: $container
        );
    }

    public function end(): void
    {
        $this->stream->close();
    }

    public function confirmAlive(): void
    {
        if ($this->stream->isOpen()) {
            return;
        }

        $status = new ContainerInspector(client: $this->client)->statusOf(id: $this->id);

        if (!$status->hasStopped()) {
            return;
        }

        $logs = $this->stream->complete();

        throw $logs->isSuccessful()
            ? ContainerStoppedUnexpectedly::withLogs(logs: $logs->getOutput(), name: $this->container->getName())
            : ContainerStoppedUnexpectedly::withoutLogs(name: $this->container->getName());
    }

    public function timeoutAfter(Duration $timeout): ContainerWaitTimeout
    {
        try {
            $logs = CommandExecution::from(
                command: DockerLastLogs::from(id: $this->id),
                execution: $this->client->readLastLogs(id: $this->id)
            )->successful();

            return ContainerWaitTimeout::forContainer(
                logs: $logs->getOutput(),
                name: $this->container->getName(),
                timeout: $timeout
            );
        } catch (DockerCommandExecutionFailed) {
            return ContainerWaitTimeout::forReadiness(timeout: $timeout);
        }
    }
}
