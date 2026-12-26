<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Client;

use TinyBlocks\DockerContainer\DockerClient;
use TinyBlocks\DockerContainer\Exceptions\DockerCommandExecutionFailed;
use TinyBlocks\DockerContainer\ExecutionCompleted;
use TinyBlocks\DockerContainer\Internal\Containers\ContainerId;
use TinyBlocks\Time\Duration;

/**
 * A Docker client that reads the logs of a container with its standard and error output merged in order.
 */
interface LogReadingClient extends DockerClient
{
    /**
     * Reads the logs the container wrote so far, within the default timeout of the client.
     *
     * @param ContainerId $id The container to read.
     * @return ExecutionCompleted The outcome, carrying the logs.
     * @throws DockerCommandExecutionFailed If the command cannot run.
     */
    public function readLogs(ContainerId $id): ExecutionCompleted;

    /**
     * Follows the logs of the container until it stops, without blocking the caller.
     *
     * @param ContainerId $id The container to follow.
     * @return CommandStream The logs, open while the container runs.
     */
    public function followLogs(ContainerId $id): CommandStream;

    /**
     * Reads the logs the container wrote so far, within the given timeout.
     *
     * @param ContainerId $id The container to read.
     * @param Duration $timeout The longest time the command may take.
     * @return ExecutionCompleted The outcome, carrying the logs.
     * @throws DockerCommandExecutionFailed If the command cannot run, or exceeds the timeout.
     */
    public function readLogsWithTimeout(ContainerId $id, Duration $timeout): ExecutionCompleted;
}
