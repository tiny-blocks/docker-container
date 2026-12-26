<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Client;

use Symfony\Component\Process\Process;
use TinyBlocks\DockerContainer\ExecutionCompleted;

final readonly class Execution implements ExecutionCompleted
{
    public function __construct(private string $output, private bool $successful)
    {
    }

    public static function from(Process $process): Execution
    {
        $output = $process->getOutput();
        $errorOutput = $process->getErrorOutput();

        return $process->isSuccessful() || trim($errorOutput) === ''
            ? new Execution(output: $output, successful: $process->isSuccessful())
            : new Execution(output: $errorOutput, successful: false);
    }

    public function getOutput(): string
    {
        return $this->output;
    }

    public function isSuccessful(): bool
    {
        return $this->successful;
    }
}
