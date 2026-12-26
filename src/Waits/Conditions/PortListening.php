<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Waits\Conditions;

use TinyBlocks\DockerContainer\InspectableContainer;
use TinyBlocks\DockerContainer\Internal\Waits\PublishedEndpoint;

/**
 * Condition that holds once a TCP port of the container accepts a connection and keeps it open.
 *
 * <p>A connection closed at once does not count, since on the host Docker accepts connections on a mapped port before
 * anything listens inside the container.</p>
 *
 * <p>The connection starts from the PHP process. On the host the port must be mapped, or <code>PortNotMapped</code> is
 * raised. Inside Docker the container must join a network the PHP process is on, see
 * <code>withNetwork()</code>.</p>
 */
final readonly class PortListening implements ContainerCondition
{
    private function __construct(private int $portOnContainer)
    {
    }

    /**
     * Creates a PortListening from a port of the container.
     *
     * @param int $portOnContainer The port inside the container.
     * @return PortListening The created condition.
     */
    public static function on(int $portOnContainer): PortListening
    {
        return new PortListening(portOnContainer: $portOnContainer);
    }

    public function isSatisfiedBy(InspectableContainer $container): bool
    {
        return PublishedEndpoint::of(container: $container, portOnContainer: $this->portOnContainer)
            ->connect()
            ->isHeldOpen();
    }
}
