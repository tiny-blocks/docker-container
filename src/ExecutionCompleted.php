<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer;

/**
 * Represents the result of a Docker command execution.
 */
interface ExecutionCompleted
{
    /**
     * Returns the output produced by the executed command.
     *
     * @return string The standard output on success, or the error output on failure. A failed command that wrote
     *                nothing to its error output yields its standard output.
     */
    public function getOutput(): string;

    /**
     * Tells whether the command execution was successful.
     *
     * @return bool True if the execution was successful, false otherwise.
     */
    public function isSuccessful(): bool;
}
