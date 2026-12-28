<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers;

use TinyBlocks\DockerContainer\Exceptions\ContainerStoppedUnexpectedly;
use TinyBlocks\DockerContainer\Exceptions\ContainerWaitTimeout;
use TinyBlocks\Time\Duration;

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

    /**
     * Creates the failure of a wait that ended while the container kept running.
     *
     * @param Duration $timeout The timeout that elapsed.
     * @return ContainerWaitTimeout The failure, which carries what the watch knows about the container.
     */
    public function timeoutAfter(Duration $timeout): ContainerWaitTimeout;
}
