<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Waits;

use TinyBlocks\DockerContainer\Internal\Containers\WatchableContainer;
use TinyBlocks\DockerContainer\Waits\Conditions\ContainerReady;
use TinyBlocks\Time\Deadline;
use TinyBlocks\Time\Duration;
use TinyBlocks\Time\Elapsed;
use TinyBlocks\Time\SystemMonotonicClock;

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
        $deadline = Deadline::after(
            clock: new SystemMonotonicClock(),
            limit: Elapsed::fromDuration(duration: $this->timeout)
        );
        $check = new TimedCheck(deadline: $deadline, condition: $this->condition);

        if ($check->isReady()) {
            return;
        }

        $watch = $this->container->watch();

        try {
            do {
                $watch->confirmAlive();
                PollInterval::BETWEEN_CHECKS->pause();

                if ($deadline->hasPassed()) {
                    throw $watch->timeoutAfter(timeout: $this->timeout);
                }
            } while (!$check->isReady());
        } finally {
            $watch->end();
        }
    }
}
