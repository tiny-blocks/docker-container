<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Exceptions;

use RuntimeException;
use Throwable;
use TinyBlocks\DockerContainer\Internal\Client\OutputTail;
use TinyBlocks\Time\Duration;

/**
 * Raised when a container does not reach the awaited state (ready or exited) within its timeout.
 */
final class ContainerWaitTimeout extends RuntimeException
{
    /**
     * Creates a ContainerWaitTimeout for a container that did not exit within the timeout.
     *
     * @param string $name The name of the container that kept running.
     * @param Duration $timeout The timeout that elapsed.
     * @return ContainerWaitTimeout The created exception.
     */
    public static function forExit(string $name, Duration $timeout): ContainerWaitTimeout
    {
        $template = 'Container <%s> did not exit within <%d> seconds.';

        return new ContainerWaitTimeout(message: sprintf($template, $name, $timeout->toSeconds()));
    }

    /**
     * Creates a ContainerWaitTimeout for an existing container that kept a transient status.
     *
     * @param string $name The name of the existing container.
     * @param string $status The status the container kept, such as "created".
     * @return ContainerWaitTimeout The created exception.
     */
    public static function forStatus(string $name, string $status): ContainerWaitTimeout
    {
        $template = 'Container <%s> stayed <%s>, so it cannot be reused. Remove it if nothing is starting it.';

        return new ContainerWaitTimeout(message: sprintf($template, $name, $status));
    }

    /**
     * Creates a ContainerWaitTimeout for a running container whose readiness condition did not hold within the timeout.
     *
     * @param string $logs The logs the container wrote so far, of which the message carries the last lines.
     * @param string $name The name of the container that was not ready.
     * @param Duration $timeout The timeout that elapsed.
     * @return ContainerWaitTimeout The created exception.
     */
    public static function forContainer(string $logs, string $name, Duration $timeout): ContainerWaitTimeout
    {
        $lines = OutputTail::from(output: $logs)->toString();
        $template = $lines === ''
            ? '%s No log lines were read from container <%s>.'
            : '%s Last log lines of container <%s>: <%s>.';

        return new ContainerWaitTimeout(
            message: sprintf(
                $template,
                ContainerWaitTimeout::forReadiness(timeout: $timeout)->getMessage(),
                $name,
                $lines
            )
        );
    }

    /**
     * Creates a ContainerWaitTimeout for a readiness condition that did not hold within the timeout.
     *
     * @param Duration $timeout The timeout that elapsed.
     * @return ContainerWaitTimeout The created exception.
     */
    public static function forReadiness(Duration $timeout): ContainerWaitTimeout
    {
        $template = 'Container readiness check timed out after <%d> seconds.';

        return new ContainerWaitTimeout(message: sprintf($template, $timeout->toSeconds()));
    }

    /**
     * Returns a copy of the ContainerWaitTimeout with the failure that caused it as the previous exception.
     *
     * @param Throwable $cause The failure that caused the timeout.
     * @return ContainerWaitTimeout The copy carrying the cause.
     */
    public function causedBy(Throwable $cause): ContainerWaitTimeout
    {
        return new ContainerWaitTimeout(message: $this->getMessage(), previous: $cause);
    }
}
