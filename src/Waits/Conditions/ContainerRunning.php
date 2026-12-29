<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Waits\Conditions;

use TinyBlocks\DockerContainer\InspectableContainer;
use TinyBlocks\DockerContainer\Internal\Waits\PollInterval;

/**
 * Condition that holds once the container is running in two readings in a row, 250 milliseconds apart.
 *
 * <p>It suits a container that has no other sign of readiness, to find one that stops as soon as it starts.</p>
 */
final readonly class ContainerRunning implements ContainerCondition
{
    private function __construct()
    {
    }

    /**
     * Creates a ContainerRunning.
     *
     * @return ContainerRunning The created condition.
     */
    public static function create(): ContainerRunning
    {
        return new ContainerRunning();
    }

    public function isSatisfiedBy(InspectableContainer $container): bool
    {
        if (!$container->isRunning()) {
            return false;
        }

        PollInterval::BETWEEN_CHECKS->pause();

        return $container->isRunning();
    }
}
