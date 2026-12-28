<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Exceptions;

use InvalidArgumentException;

/**
 * Raised when Docker, or the client that stands in for it, reports an empty ID for a container it created.
 */
final class ContainerIdEmpty extends InvalidArgumentException
{
    public function __construct()
    {
        parent::__construct(message: 'Container ID cannot be empty.');
    }
}
