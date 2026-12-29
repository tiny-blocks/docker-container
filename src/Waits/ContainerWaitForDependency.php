<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Waits;

use TinyBlocks\DockerContainer\ContainerStarted;
use TinyBlocks\DockerContainer\Internal\Containers\UnwatchedContainer;
use TinyBlocks\DockerContainer\Internal\Containers\WatchableContainer;
use TinyBlocks\DockerContainer\Internal\Waits\ReadinessPoll;
use TinyBlocks\DockerContainer\Waits\Conditions\ContainerReady;
use TinyBlocks\Time\Duration;

/**
 * Wait strategy that polls a readiness condition until it holds or the timeout elapses.
 *
 * <p>The condition is checked at least once, even when the timeout is zero, and again 250 milliseconds after each
 * check that fails. The time each check takes counts toward the timeout, which defaults to 30 seconds.</p>
 *
 * <p>Applied after a container starts, it also ends as soon as that container stops, with
 * <code>ContainerStoppedUnexpectedly</code>.</p>
 */
final readonly class ContainerWaitForDependency implements ContainerWaitBeforeStarted, ContainerWaitAfterStarted
{
    private const int DEFAULT_TIMEOUT_IN_SECONDS = 30;

    private function __construct(private Duration $timeout, private ContainerReady $condition)
    {
    }

    /**
     * Creates a ContainerWaitForDependency that waits until the condition holds, within the default timeout.
     *
     * @param ContainerReady $condition The readiness condition to poll.
     * @return ContainerWaitForDependency The created wait strategy.
     */
    public static function untilReady(ContainerReady $condition): ContainerWaitForDependency
    {
        return new ContainerWaitForDependency(
            timeout: Duration::fromSeconds(seconds: self::DEFAULT_TIMEOUT_IN_SECONDS),
            condition: $condition
        );
    }

    public function waitAfter(ContainerStarted $containerStarted): void
    {
        $container = $containerStarted instanceof WatchableContainer ? $containerStarted : new UnwatchedContainer();

        new ReadinessPoll(timeout: $this->timeout, condition: $this->condition, container: $container)->untilReady();
    }

    public function waitBefore(): void
    {
        $container = new UnwatchedContainer();

        new ReadinessPoll(timeout: $this->timeout, condition: $this->condition, container: $container)->untilReady();
    }

    /**
     * Returns a copy of the ContainerWaitForDependency with the timeout replaced.
     *
     * <p>Each Docker command of a check receives only the time that is left, rounded up to a whole second and never
     * below one. A command that reaches it is given up, not ended, and may go on inside the container. The wait
     * succeeds when a check that is still running as the time ends passes.</p>
     *
     * @param Duration $timeout The longest time to wait for the condition to hold.
     * @return ContainerWaitForDependency The copy with the new timeout.
     */
    public function withTimeout(Duration $timeout): ContainerWaitForDependency
    {
        return clone($this, ['timeout' => $timeout]);
    }
}
