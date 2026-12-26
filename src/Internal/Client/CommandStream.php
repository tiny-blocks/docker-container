<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Client;

use TinyBlocks\DockerContainer\Exceptions\DockerCommandExecutionFailed;
use TinyBlocks\DockerContainer\ExecutionCompleted;

/**
 * The output of a Docker command read apart from the caller, with the standard and the error output merged.
 */
interface CommandStream
{
    /**
     * Ends the command, whether it finished or not, and frees what the stream holds.
     */
    public function close(): void;

    /**
     * Tells whether the command is still writing.
     *
     * @return bool True while the command runs, false otherwise.
     */
    public function isOpen(): bool;

    /**
     * Waits until the command ends and returns its outcome.
     *
     * @return ExecutionCompleted The outcome, carrying everything the command wrote.
     * @throws DockerCommandExecutionFailed If the command cannot run.
     */
    public function complete(): ExecutionCompleted;
}
