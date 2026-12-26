<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer;

/**
 * The TCP ports of a container, looked up by the port inside the container.
 */
interface MappedPorts
{
    /**
     * Returns the port on the host that a port of the container is mapped to.
     *
     * @param int $portOnContainer The port inside the container.
     * @return int|null The port on the host, or null if the port is not mapped.
     */
    public function hostPortOf(int $portOnContainer): ?int;

    /**
     * Returns the port to connect to in order to reach a port of the container.
     *
     * <p>It goes together with {@see Address::getHostForConnection()}. Inside Docker it is the port of the container
     * itself, and on the host it is the port on the host it is mapped to.</p>
     *
     * @param int $portOnContainer The port inside the container.
     * @return int|null The port to connect to, or null on the host if the port is not mapped.
     */
    public function connectionPortOf(int $portOnContainer): ?int;
}
