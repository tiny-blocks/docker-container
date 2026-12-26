<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Client;

use Symfony\Component\Process\Process;
use TinyBlocks\DockerContainer\DockerCommand;
use TinyBlocks\DockerContainer\DockerCommandWithTimeout;
use TinyBlocks\DockerContainer\ExecutionCompleted;
use TinyBlocks\DockerContainer\Internal\Commands\DockerLogs;
use TinyBlocks\DockerContainer\Internal\Commands\DockerLogsFollowed;
use TinyBlocks\DockerContainer\Internal\Containers\ContainerId;
use TinyBlocks\Time\Duration;

final readonly class CommandLineDockerClient implements LogReadingClient
{
    private const string MERGED_LOGS = 'docker logs "${:CONTAINER}" 2>&1';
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

    public function executeWithTimeout(DockerCommandWithTimeout $command): ExecutionCompleted
    {
        $process = new Process(command: $command->toArguments(), timeout: $command->timeout()->toSeconds());

        return new CommandLine(command: $command, process: $process)->run();
    }

    public function readLogsWithTimeout(ContainerId $id, Duration $timeout): ExecutionCompleted
    {
        $process = Process::fromShellCommandline(
            command: self::MERGED_LOGS,
            env: ['CONTAINER' => $id->value],
            timeout: $timeout->toSeconds()
        );

        return new CommandLine(command: DockerLogs::from(id: $id), process: $process)->run();
    }
}
