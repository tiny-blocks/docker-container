<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Client;

use Symfony\Component\Process\Process;
use TinyBlocks\DockerContainer\DockerCommand;
use TinyBlocks\DockerContainer\DockerCommandWithTimeout;
use TinyBlocks\DockerContainer\ExecutionCompleted;
use TinyBlocks\DockerContainer\Internal\Commands\DockerLastLogs;
use TinyBlocks\DockerContainer\Internal\Commands\DockerLogs;
use TinyBlocks\DockerContainer\Internal\Commands\DockerLogsFollowed;
use TinyBlocks\DockerContainer\Internal\Containers\ContainerId;
use TinyBlocks\Time\Duration;

final readonly class CommandLineDockerClient implements LogReadingClient
{
    private const int DEFAULT_TIMEOUT_IN_SECONDS = 60;

    public function execute(DockerCommand $command): ExecutionCompleted
    {
        return new CommandLine(command: $command, process: new Process(command: $command->toArguments()))->run();
    }

    public function readLogs(ContainerId $id): ExecutionCompleted
    {
        return $this->readLogsWithTimeout(
            id: $id,
            timeout: Duration::fromSeconds(seconds: self::DEFAULT_TIMEOUT_IN_SECONDS)
        );
    }

    public function followLogs(ContainerId $id): CommandStream
    {
        return ProcessStream::open(command: DockerLogsFollowed::from(id: $id));
    }

    public function readLastLogs(ContainerId $id): ExecutionCompleted
    {
        return $this->readLastLogsWithTimeout(
            id: $id,
            timeout: Duration::fromSeconds(seconds: self::DEFAULT_TIMEOUT_IN_SECONDS)
        );
    }

    public function executeWithTimeout(DockerCommandWithTimeout $command): ExecutionCompleted
    {
        $process = new Process(command: $command->toArguments(), timeout: $command->timeout()->toSeconds());

        return new CommandLine(command: $command, process: $process)->run();
    }

    public function readLogsWithTimeout(ContainerId $id, Duration $timeout): ExecutionCompleted
    {
        return new MergedCommandLine(command: DockerLogs::from(id: $id), timeout: $timeout)->run();
    }

    public function readLastLogsWithTimeout(ContainerId $id, Duration $timeout): ExecutionCompleted
    {
        return new MergedCommandLine(command: DockerLastLogs::from(id: $id), timeout: $timeout)->run();
    }
}
