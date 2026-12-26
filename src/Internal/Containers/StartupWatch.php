<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers;

use TinyBlocks\DockerContainer\DockerClient;
use TinyBlocks\DockerContainer\Exceptions\ContainerStoppedUnexpectedly;
use TinyBlocks\DockerContainer\Internal\Client\CommandStream;
use TinyBlocks\DockerContainer\Internal\Commands\DockerInspect;

final readonly class StartupWatch implements ContainerWatch
{
    private function __construct(
        private ContainerId $id,
        private Name $name,
        private DockerClient $client,
        private CommandStream $stream
    ) {
    }

    public static function begin(ContainerId $id, Name $name, DockerClient $client): StartupWatch
    {
        $stream = ContainerLogs::from(id: $id, client: $client)->follow();

        return new StartupWatch(id: $id, name: $name, client: $client, stream: $stream);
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

        $status = new ContainerInspector(client: $this->client)->statusOf(command: DockerInspect::from(id: $this->id));

        if (!$status->hasStopped()) {
            return;
        }

        $logs = $this->stream->complete();

        throw $logs->isSuccessful()
            ? ContainerStoppedUnexpectedly::withLogs(name: $this->name->value, logs: $logs->getOutput())
            : ContainerStoppedUnexpectedly::withoutLogs(name: $this->name->value);
    }
}
