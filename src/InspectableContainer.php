<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer;

use TinyBlocks\DockerContainer\Exceptions\DockerCommandExecutionFailed;

/**
 * A started container whose logs, state and mapped ports can be read at any moment.
 *
 * <p>Every container the library starts or reuses is one, so the wait strategies applied after the start rely on
 * it.</p>
 */
interface InspectableContainer extends ContainerStarted
{
    /**
     * Returns the logs the container wrote so far, its standard and its error output together.
     *
     * <p>Docker discards the logs of a container it removes, which by default happens as soon as the container
     * stops. Create the container with <code>withoutAutoRemove()</code> to read them afterward. A custom
     * {@see DockerClient} yields what it returns for <code>docker logs</code>.</p>
     *
     * @return string The logs.
     * @throws DockerCommandExecutionFailed If the logs cannot be read, as when the container no longer exists.
     */
    public function getLogs(): string;

    /**
     * Tells whether the health check of the container passes at this moment.
     *
     * @return bool True if Docker reports the container as healthy, false otherwise, which includes a container
     *              whose image declares no health check, or that no longer exists.
     * @throws DockerCommandExecutionFailed If the container cannot be inspected.
     */
    public function isHealthy(): bool;

    /**
     * Tells whether the container is running at this moment.
     *
     * @return bool True if Docker reports the container as running, false otherwise, which includes a container
     *              that no longer exists.
     * @throws DockerCommandExecutionFailed If the container cannot be inspected.
     */
    public function isRunning(): bool;

    /**
     * Returns the ports of the container, looked up by the port inside the container.
     *
     * @return MappedPorts The mapped ports.
     */
    public function getMappedPorts(): MappedPorts;
}
