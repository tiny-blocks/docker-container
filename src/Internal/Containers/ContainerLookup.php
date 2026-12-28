<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers;

use TinyBlocks\DockerContainer\Exceptions\ContainerNotReusable;
use TinyBlocks\DockerContainer\Exceptions\ContainerStoppedUnexpectedly;
use TinyBlocks\DockerContainer\Exceptions\ContainerWaitTimeout;
use TinyBlocks\DockerContainer\Exceptions\DockerCommandExecutionFailed;
use TinyBlocks\DockerContainer\Internal\Client\LogReadingClient;
use TinyBlocks\DockerContainer\Internal\Commands\DockerInspect;
use TinyBlocks\DockerContainer\Waits\ContainerWaitForDependency;

final readonly class ContainerLookup
{
    public function __construct(private LogReadingClient $client)
    {
    }

    public function byId(ContainerId $id, Name $name): Started
    {
        $command = DockerInspect::from(id: $id);
        $execution = $this->client->execute(command: $command);
        $inspection = ContainerInspection::tryFrom(output: $execution->getOutput());

        if (!is_null($inspection)) {
            return Started::from(id: $id, name: $name, client: $this->client, inspection: $inspection);
        }

        throw ContainerStatus::fromFailure(output: $execution->getOutput())->hasStopped()
            ? ContainerStoppedUnexpectedly::withoutLogs(name: $name->value)
            : DockerCommandExecutionFailed::fromCommand(command: $command, execution: $execution);
    }

    public function byName(Name $name): ?Started
    {
        $inspection = new ContainerInspector(client: $this->client)->named(name: $name);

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
        $inspection = new ContainerInspector(client: $this->client)->named(name: $name);

        return is_null($inspection) || !$inspection->isSettling();
    }
}
