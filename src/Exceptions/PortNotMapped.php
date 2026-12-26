<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Exceptions;

use InvalidArgumentException;

/**
 * Raised when a wait strategy needs a port of the container that is not mapped to the host.
 */
final class PortNotMapped extends InvalidArgumentException
{
    public function __construct(string $name, int $portOnContainer)
    {
        $template = 'Port <%d> of container <%s> is not mapped to the host. Map it with withPortMapping().';

        parent::__construct(message: sprintf($template, $portOnContainer, $name));
    }
}
