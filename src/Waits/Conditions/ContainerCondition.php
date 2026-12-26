<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Waits\Conditions;

use TinyBlocks\DockerContainer\Exceptions\DockerCommandExecutionFailed;
use TinyBlocks\DockerContainer\InspectableContainer;

/**
 * A condition on a started container, polled by <code>ContainerWaitForCondition</code>.
 */
interface ContainerCondition
{
    /**
     * Tells whether the container satisfies the condition at this moment.
     *
     * @param InspectableContainer $container The started container.
     * @return bool True if the condition is satisfied, false otherwise.
     * @throws DockerCommandExecutionFailed If the container cannot be read, which counts as not satisfied yet.
     */
    public function isSatisfiedBy(InspectableContainer $container): bool;
}
