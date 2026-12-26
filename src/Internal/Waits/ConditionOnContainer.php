<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Waits;

use TinyBlocks\DockerContainer\Exceptions\DockerCommandExecutionFailed;
use TinyBlocks\DockerContainer\InspectableContainer;
use TinyBlocks\DockerContainer\Waits\Conditions\ContainerCondition;
use TinyBlocks\DockerContainer\Waits\Conditions\ContainerReady;

final readonly class ConditionOnContainer implements ContainerReady
{
    public function __construct(private ContainerCondition $condition, private InspectableContainer $container)
    {
    }

    public function isReady(): bool
    {
        try {
            return $this->condition->isSatisfiedBy(container: $this->container);
        } catch (DockerCommandExecutionFailed) {
            return false;
        }
    }
}
