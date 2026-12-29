<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Waits;

use TinyBlocks\DockerContainer\ContainerStarted;
use TinyBlocks\DockerContainer\Exceptions\ContainerNotInspectable;
use TinyBlocks\DockerContainer\InspectableContainer;
use TinyBlocks\DockerContainer\Internal\Waits\ConditionOnContainer;
use TinyBlocks\DockerContainer\Waits\Conditions\ContainerCondition;
use TinyBlocks\Time\Duration;

/**
 * Wait strategy that polls a condition on the container that has just started, until it is satisfied or the timeout
 * elapses.
 *
 * <p>The condition is checked at least once, and again 250 milliseconds after each check that fails. The timeout
 * defaults to 30 seconds. A container that stops while the strategy waits ends it at once, with
 * <code>ContainerStoppedUnexpectedly</code> carrying the last log lines.</p>
 */
final readonly class ContainerWaitForCondition implements ContainerWaitAfterStarted
{
    private const int DEFAULT_TIMEOUT_IN_SECONDS = 30;

    private function __construct(private Duration $timeout, private ContainerCondition $condition)
    {
    }

    /**
     * Creates a ContainerWaitForCondition that waits until the condition is satisfied, within the default timeout.
     *
     * @param ContainerCondition $condition The condition to poll.
     * @return ContainerWaitForCondition The created wait strategy.
     */
    public static function untilSatisfied(ContainerCondition $condition): ContainerWaitForCondition
    {
        return new ContainerWaitForCondition(
            timeout: Duration::fromSeconds(seconds: self::DEFAULT_TIMEOUT_IN_SECONDS),
            condition: $condition
        );
    }

    public function waitAfter(ContainerStarted $containerStarted): void
    {
        if (!$containerStarted instanceof InspectableContainer) {
            throw new ContainerNotInspectable(name: $containerStarted->getName());
        }

        $condition = new ConditionOnContainer(condition: $this->condition, container: $containerStarted);

        ContainerWaitForDependency::untilReady(condition: $condition)
            ->withTimeout(timeout: $this->timeout)
            ->waitAfter(containerStarted: $containerStarted);
    }

    /**
     * Returns a copy of the ContainerWaitForCondition with the timeout replaced.
     *
     * <p>Each Docker command of a check receives only the time that is left, rounded up to a whole second and never
     * below one. A command that reaches it is given up, not ended, and may go on inside the container. The wait
     * succeeds when a check that is still running as the time ends passes.</p>
     *
     * @param Duration $timeout The longest time to wait for the condition to be satisfied.
     * @return ContainerWaitForCondition The copy with the new timeout.
     */
    public function withTimeout(Duration $timeout): ContainerWaitForCondition
    {
        return clone($this, ['timeout' => $timeout]);
    }
}
