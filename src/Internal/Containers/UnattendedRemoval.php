<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers;

use TinyBlocks\DockerContainer\DisposableContainer;
use TinyBlocks\DockerContainer\Exceptions\DockerCommandExecutionFailed;

final readonly class UnattendedRemoval
{
    public function __construct(private DisposableContainer $container)
    {
    }

    public function remove(): void
    {
        try {
            $this->container->remove();
        } catch (DockerCommandExecutionFailed $failure) {
            error_log($failure->getMessage());
        }
    }
}
