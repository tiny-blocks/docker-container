<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Waits;

use TinyBlocks\DockerContainer\Exceptions\ContainerWaitTimeout;
use TinyBlocks\DockerContainer\Internal\Containers\WatchableContainer;
use TinyBlocks\DockerContainer\Waits\Conditions\ContainerReady;
use TinyBlocks\Time\Duration;

final readonly class ReadinessPoll
{
    private const int NANOSECONDS_PER_SECOND = 1_000_000_000;
    private const int INTERVAL_IN_MICROSECONDS = 250_000;

    public function __construct(
        private Duration $timeout,
        private ContainerReady $condition,
        private WatchableContainer $container
    ) {
    }

    public function untilReady(): void
    {
        $deadline = (hrtime(true) + ($this->timeout->toSeconds() * self::NANOSECONDS_PER_SECOND));

        if ($this->condition->isReady()) {
            return;
        }

        $watch = $this->container->watch();

        try {
            do {
                $watch->confirmAlive();
                usleep(self::INTERVAL_IN_MICROSECONDS);

                if (hrtime(true) >= $deadline) {
                    throw ContainerWaitTimeout::forReadiness(timeout: $this->timeout);
                }
            } while (!$this->condition->isReady());
        } finally {
            $watch->end();
        }
    }
}
