<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers;

use TinyBlocks\DockerContainer\Exceptions\ContainerWaitTimeout;
use TinyBlocks\Time\Duration;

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

    public function timeoutAfter(Duration $timeout): ContainerWaitTimeout
    {
        return ContainerWaitTimeout::forReadiness(timeout: $timeout);
    }
}
