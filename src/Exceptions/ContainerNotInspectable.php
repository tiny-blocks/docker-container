<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Exceptions;

use InvalidArgumentException;
use TinyBlocks\DockerContainer\InspectableContainer;

/**
 * Raised when a condition is awaited on a container that is not an {@see InspectableContainer}.
 */
final class ContainerNotInspectable extends InvalidArgumentException
{
    public function __construct(string $name)
    {
        $template = 'Container <%s> does not implement <%s>, so no condition can be awaited on it.';

        parent::__construct(message: sprintf($template, $name, InspectableContainer::class));
    }
}
