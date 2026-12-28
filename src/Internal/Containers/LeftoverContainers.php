<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers;

use TinyBlocks\Collection\Collection;
use TinyBlocks\DockerContainer\DockerClient;
use TinyBlocks\DockerContainer\Internal\Client\TolerantExecutor;
use TinyBlocks\DockerContainer\Internal\Commands\DockerList;
use TinyBlocks\DockerContainer\Internal\Commands\DockerRemove;

final readonly class LeftoverContainers
{
    public function __construct(private DockerClient $client)
    {
    }

    public function remove(ContainerId $id): void
    {
        new TolerantExecutor(client: $this->client)->execute(command: DockerRemove::from(id: $id));
    }

    public function removeNeverStarted(Name $name): void
    {
        $listing = new TolerantExecutor(client: $this->client)->execute(command: DockerList::from(name: $name));

        if (!$listing->isSuccessful()) {
            return;
        }

        Collection::createFrom(elements: explode(PHP_EOL, trim($listing->getOutput())))
            ->filter()
            ->each(actions: fn(string $id) => $this->remove(id: ContainerId::from(value: $id)));
    }
}
