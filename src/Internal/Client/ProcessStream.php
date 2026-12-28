<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Client;

use TinyBlocks\DockerContainer\DockerCommand;
use TinyBlocks\DockerContainer\ExecutionCompleted;

final readonly class ProcessStream implements CommandStream
{
    private const int SIGKILL = 9;

    private function __construct(private mixed $output, private mixed $process)
    {
    }

    public static function open(DockerCommand $command): ProcessStream
    {
        $output = tmpfile();
        $descriptors = [['pipe', 'r'], $output, $output];

        return new ProcessStream(output: $output, process: proc_open($command->toArguments(), $descriptors, $pipes));
    }

    public function close(): void
    {
        if (is_resource($this->process)) {
            proc_terminate($this->process, self::SIGKILL);
            proc_close($this->process);
        }

        fclose($this->output);
    }

    public function isOpen(): bool
    {
        return is_resource($this->process) && proc_get_status($this->process)['running'];
    }

    public function complete(): ExecutionCompleted
    {
        $exitCode = is_resource($this->process) ? proc_close($this->process) : null;
        rewind($this->output);

        return new Execution(output: (string)stream_get_contents($this->output), exitCode: $exitCode);
    }
}
