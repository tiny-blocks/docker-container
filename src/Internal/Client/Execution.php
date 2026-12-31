<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Client;

use Symfony\Component\Process\Process;
use TinyBlocks\DockerContainer\Exceptions\DockerCommandExecutionFailed;
use TinyBlocks\DockerContainer\ExecutionCompleted;

final readonly class Execution implements ExecutionCompleted
{
    public function __construct(private string $output, private ?int $exitCode)
    {
    }

    public static function from(Process $process): Execution
    {
        $output = $process->getOutput();
        $errorOutput = $process->getErrorOutput();
        $isOutputMeaningful = $process->isSuccessful() || trim($errorOutput) === '';

        return new Execution(
            output: $isOutputMeaningful ? $output : $errorOutput,
            exitCode: $process->getExitCode()
        );
    }

    public static function joined(ExecutionCompleted $first, ExecutionCompleted $last): Execution
    {
        return new Execution(output: implode(PHP_EOL, [$first->output(), $last->output()]), exitCode: 0);
    }

    public static function neverCompleted(DockerCommandExecutionFailed $failure): Execution
    {
        return new Execution(output: $failure->getMessage(), exitCode: null);
    }

    public function output(): string
    {
        return $this->output;
    }

    public function isSuccessful(): bool
    {
        return $this->exitCode === 0;
    }
}
