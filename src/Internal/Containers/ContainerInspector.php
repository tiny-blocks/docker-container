<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers;

use TinyBlocks\DockerContainer\DockerClient;
use TinyBlocks\DockerContainer\DockerCommand;

final readonly class ContainerInspector
{
    public function __construct(private DockerClient $client)
    {
    }

    public function inspect(DockerCommand $command): ?ContainerInspection
    {
        return ContainerInspection::tryFrom(output: $this->client->execute(command: $command)->getOutput());
    }

    public function statusOf(DockerCommand $command): ContainerStatus
    {
        $output = $this->client->execute(command: $command)->getOutput();

        return (
            ContainerInspection::tryFrom(output: $output)?->status() ?? ContainerStatus::fromFailure(output: $output)
        );
    }
}
