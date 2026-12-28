<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Exceptions;

use RuntimeException;
use TinyBlocks\DockerContainer\Internal\Client\OutputTail;

/**
 * Raised when a container stops before it is handed over, as while a wait strategy still waits for it to be ready.
 */
final class ContainerStoppedUnexpectedly extends RuntimeException
{
    /**
     * Creates a ContainerStoppedUnexpectedly from the logs of the container.
     *
     * @param string $logs The logs the container wrote, of which the message carries the last lines.
     * @param string $name The name of the container that stopped.
     * @return ContainerStoppedUnexpectedly The created exception.
     */
    public static function withLogs(string $logs, string $name): ContainerStoppedUnexpectedly
    {
        $template = 'Container <%s> stopped before it was ready. Last log lines: <%s>.';

        return new ContainerStoppedUnexpectedly(
            message: sprintf($template, $name, OutputTail::from(output: $logs)->toString())
        );
    }

    /**
     * Creates a ContainerStoppedUnexpectedly for a container whose logs Docker discarded before they were read.
     *
     * @param string $name The name of the container that stopped.
     * @return ContainerStoppedUnexpectedly The created exception.
     */
    public static function withoutLogs(string $name): ContainerStoppedUnexpectedly
    {
        $template = 'Container <%s> stopped before it was ready. Use withoutAutoRemove() to keep its logs.';

        return new ContainerStoppedUnexpectedly(message: sprintf($template, $name));
    }
}
