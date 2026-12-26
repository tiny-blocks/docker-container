<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers;

use TinyBlocks\DockerContainer\DockerClient;
use TinyBlocks\DockerContainer\Exceptions\ContainerNotReusable;
use TinyBlocks\DockerContainer\Exceptions\ContainerWaitTimeout;
use TinyBlocks\DockerContainer\Internal\Commands\DockerInspect;
use TinyBlocks\DockerContainer\Internal\Commands\DockerLookup;
use TinyBlocks\DockerContainer\Internal\Exceptions\DockerContainerNotFound;
use TinyBlocks\DockerContainer\Waits\ContainerWaitForDependency;

final readonly class ContainerLookup
{
    public function __construct(private DockerClient $client)
    {
    }

    public function byId(ContainerId $id, Name $name): Started
    {
        $inspection = new ContainerInspector(client: $this->client)->inspect(command: DockerInspect::from(id: $id));

        if (is_null($inspection)) {
            throw new DockerContainerNotFound(name: $name);
        }

        return Started::from(id: $id, name: $name, client: $this->client, inspection: $inspection);
    }

    public function byName(Name $name): ?Started
    {
        $inspection = new ContainerInspector(client: $this->client)->inspect(command: DockerLookup::from(name: $name));

        if (is_null($inspection)) {
            return null;
        }

        if ($inspection->isSettling()) {
            try {
                ContainerWaitForDependency::untilReady(condition: ContainerSettled::from(name: $name, lookup: $this))
                    ->waitBefore();
            } catch (ContainerWaitTimeout $timeout) {
                throw ContainerWaitTimeout::forStatus(name: $name->value, status: $inspection->status()->value)
                    ->causedBy(cause: $timeout);
            }

            return $this->byName(name: $name);
        }

        if (!$inspection->status()->isReusable()) {
            throw new ContainerNotReusable(name: $name->value, status: $inspection->status()->value);
        }

        return Started::from(
            id: $inspection->toContainerId(),
            name: $name,
            client: $this->client,
            inspection: $inspection
        );
    }

    public function hasSettled(Name $name): bool
    {
        $inspection = new ContainerInspector(client: $this->client)->inspect(command: DockerLookup::from(name: $name));

        return is_null($inspection) || !$inspection->isSettling();
    }

    public function wasNeverStarted(ContainerId $id): bool
    {
        return new ContainerInspector(client: $this->client)
            ->statusOf(command: DockerInspect::from(id: $id))
            ->wasNeverStarted();
    }
}
