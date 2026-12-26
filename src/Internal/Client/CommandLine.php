<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Client;

use Symfony\Component\Process\Process;
use Throwable;
use TinyBlocks\DockerContainer\DockerCommand;

final readonly class CommandLine
{
    public function __construct(private DockerCommand $command, private Process $process)
    {
    }

    public function run(): Execution
    {
        try {
            $this->process->run();
        } catch (Throwable $exception) {
            throw CommandInterruption::from(
                reason: $exception,
                command: $this->command,
                process: $this->process
            )->toFailure();
        }

        return Execution::from(process: $this->process);
    }
}
