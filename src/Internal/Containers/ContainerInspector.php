<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers;

use TinyBlocks\DockerContainer\DockerClient;
use TinyBlocks\DockerContainer\Internal\Client\StrictExecutor;
use TinyBlocks\DockerContainer\Internal\Commands\DockerInspect;
use TinyBlocks\DockerContainer\Internal\Commands\DockerLookup;

final readonly class ContainerInspector
{
    public function __construct(private DockerClient $client)
    {
    }

    public function find(ContainerId $id): ?ContainerInspection
    {
        $execution = new StrictExecutor(client: $this->client)
            ->executeToleratingAbsence(command: DockerInspect::from(id: $id));

        return ContainerInspection::tryFrom(output: $execution->output());
    }

    public function named(Name $name): ?ContainerInspection
    {
        $execution = $this->client->execute(command: DockerLookup::from(name: $name));
        $inspection = ContainerInspection::tryFrom(output: $execution->output());

        return $inspection?->belongsTo(name: $name) === true ? $inspection : null;
    }

    public function statusOf(ContainerId $id): ContainerStatus
    {
        $output = $this->client->execute(command: DockerInspect::from(id: $id))->output();

        return (
            ContainerInspection::tryFrom(output: $output)?->status() ?? ContainerStatus::fromFailure(output: $output)
        );
    }
}
