<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers;

/**
 * A container that can be watched while a wait strategy polls it.
 */
interface WatchableContainer
{
    /**
     * Begins a watch over the container.
     *
     * @return ContainerWatch The watch, which the caller must end.
     */
    public function watch(): ContainerWatch;
}
