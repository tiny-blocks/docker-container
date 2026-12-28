<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer;

use TinyBlocks\DockerContainer\Exceptions\DockerCommandExecutionFailed;

/**
 * A started container this process owns alone, so it may remove the container once done with it.
 */
interface DisposableContainer extends ContainerStarted
{
    /**
     * Forcefully removes the container and its anonymous volumes, then prunes the unused networks created by the
     * library.
     *
     * <p>A container that is already gone counts as removed.</p>
     *
     * @throws DockerCommandExecutionFailed If the container cannot be removed.
     */
    public function remove(): void;

    /**
     * Registers the container to be removed when the PHP process exits.
     *
     * <p>A removal that fails then is written to the error log of PHP, and stops no other shutdown function.</p>
     */
    public function stopOnShutdown(): void;
}
