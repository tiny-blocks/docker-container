<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Client;

use Symfony\Component\Process\Process;
use TinyBlocks\DockerContainer\DockerCommand;
use TinyBlocks\Time\Duration;

final readonly class MergedCommandLine
{
    public function __construct(private DockerCommand $command, private Duration $timeout)
    {
    }

    public function run(): Execution
    {
        $template = '%s 2>&1';
        $commandLine = new Process(command: $this->command->toArguments())->getCommandLine();
        $process = Process::fromShellCommandline(
            command: sprintf($template, $commandLine),
            timeout: $this->timeout->toSeconds()
        );

        return new CommandLine(command: $this->command, process: $process)->run();
    }
}
