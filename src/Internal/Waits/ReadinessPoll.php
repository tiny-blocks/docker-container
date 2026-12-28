<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Waits;

use TinyBlocks\DockerContainer\Internal\Containers\WatchableContainer;
use TinyBlocks\DockerContainer\Waits\Conditions\ContainerReady;
use TinyBlocks\Time\Duration;

final readonly class ReadinessPoll
{
    public function __construct(
        private Duration $timeout,
        private ContainerReady $condition,
        private WatchableContainer $container
    ) {
    }

    public function untilReady(): void
    {
        $deadline = Deadline::after(timeout: $this->timeout);

        if ($this->condition->isReady()) {
            return;
        }

        $watch = $this->container->watch();

        try {
            do {
                $watch->confirmAlive();
                $deadline->pause();

                if ($deadline->hasPassed()) {
                    throw $watch->timeoutAfter(timeout: $this->timeout);
                }
            } while (!$this->condition->isReady());
        } finally {
            $watch->end();
        }
    }
}
