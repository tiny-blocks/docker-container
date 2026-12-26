<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers;

final readonly class UnwatchedContainer implements ContainerWatch, WatchableContainer
{
    public function end(): void
    {
    }

    public function watch(): ContainerWatch
    {
        return $this;
    }

    public function confirmAlive(): void
    {
    }
}
