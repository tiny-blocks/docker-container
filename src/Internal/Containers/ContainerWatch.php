<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers;

use TinyBlocks\DockerContainer\Exceptions\ContainerStoppedUnexpectedly;

/**
 * Watches a container while a wait strategy polls it, so a container that stops ends the wait at once.
 */
interface ContainerWatch
{
    /**
     * Ends the watch and frees what it holds.
     */
    public function end(): void;

    /**
     * Raises the failure of a container that stopped since the watch began, and does nothing otherwise.
     *
     * @throws ContainerStoppedUnexpectedly If the container stopped.
     */
    public function confirmAlive(): void;
}
