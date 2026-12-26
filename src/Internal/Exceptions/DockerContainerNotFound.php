<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Exceptions;

use RuntimeException;
use TinyBlocks\DockerContainer\Internal\Containers\Name;

final class DockerContainerNotFound extends RuntimeException
{
    public function __construct(Name $name)
    {
        $template = 'Docker container with name <%s> was not found. It may have stopped at startup.';

        parent::__construct(message: sprintf($template, $name->value));
    }
}
