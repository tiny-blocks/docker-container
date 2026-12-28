<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers;

use TinyBlocks\DockerContainer\Exceptions\DockerCommandExecutionFailed;

final readonly class SharedStart
{
    public function __construct(private Name $name, private ContainerLookup $lookup, private ContainerStartup $startup)
    {
    }

    public function startOrJoin(array $commands): Shared
    {
        $winner = null;
        $conflict = null;
        $this->startup->waitBeforeRun();

        while (is_null($winner)) {
            try {
                $id = $this->startup->launch(commands: $commands);
            } catch (DockerCommandExecutionFailed $failure) {
                $conflict ??= NameConflict::begin(name: $this->name, lookup: $this->lookup);
                $winner = $conflict->winnerAfter(failure: $failure);

                continue;
            }

            return Shared::created(containerStarted: $this->startup->handOver(id: $id));
        }

        return Shared::reused(containerStarted: $winner);
    }
}
