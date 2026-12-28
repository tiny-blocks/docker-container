<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Exceptions;

use InvalidArgumentException;

/**
 * Raised when Docker, or the client that stands in for it, reports a container ID shorter than 12 characters.
 */
final class ContainerIdTooShort extends InvalidArgumentException
{
    public function __construct(string $containerId, int $minimumLength)
    {
        $template = 'Container ID <%s> is too short. Minimum length is <%d> characters.';

        parent::__construct(message: sprintf($template, $containerId, $minimumLength));
    }
}
