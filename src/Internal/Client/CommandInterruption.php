<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Client;

use Symfony\Component\Process\Process;
use Throwable;
use TinyBlocks\DockerContainer\DockerCommand;
use TinyBlocks\DockerContainer\Exceptions\DockerCommandExecutionFailed;

final readonly class CommandInterruption
{
    private function __construct(private Throwable $reason, private DockerCommand $command, private Process $process)
    {
    }

    public static function from(Throwable $reason, DockerCommand $command, Process $process): CommandInterruption
    {
        return new CommandInterruption(reason: $reason, command: $command, process: $process);
    }

    public function toFailure(): DockerCommandExecutionFailed
    {
        $command = CommandText::from(arguments: $this->command->toArguments())->toString();
        $reason = str_replace($this->process->getCommandLine(), $command, $this->reason->getMessage());

        if (!$this->process->isStarted()) {
            return DockerCommandExecutionFailed::from(reason: $reason, command: $command);
        }

        $execution = Execution::from(process: $this->process);
        $template = '%s Output: <%s>.';

        return DockerCommandExecutionFailed::from(
            reason: sprintf($template, $reason, OutputTail::from(output: $execution->getOutput())->toString()),
            command: $command
        );
    }
}
