<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Exceptions;

use RuntimeException;

/**
 * Raised when a container with the requested name exists but does not run, so it cannot be reused.
 */
final class ContainerNotReusable extends RuntimeException
{
    public function __construct(string $name, string $status)
    {
        $template = 'Container <%s> exists but is <%s>, so it cannot be reused. Bring it back up or remove it.';

        parent::__construct(message: sprintf($template, $name, $status));
    }
}
