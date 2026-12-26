<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Client;

use TinyBlocks\DockerContainer\DockerCommand;
use TinyBlocks\DockerContainer\ExecutionCompleted;

final readonly class ProcessStream implements CommandStream
{
    private const int SIGKILL = 9;
    private const string FILE_PREFIX = 'docker-container-';

    private function __construct(private string $path, private mixed $process)
    {
    }

    public static function open(DockerCommand $command): ProcessStream
    {
        $path = (string)tempnam(sys_get_temp_dir(), self::FILE_PREFIX);
        $descriptors = [['pipe', 'r'], ['file', $path, 'w'], ['redirect', 1]];

        return new ProcessStream(path: $path, process: proc_open($command->toArguments(), $descriptors, $pipes));
    }

    public function close(): void
    {
        if (is_resource($this->process)) {
            proc_terminate($this->process, self::SIGKILL);
            proc_close($this->process);
        }

        unlink($this->path);
    }

    public function isOpen(): bool
    {
        return is_resource($this->process) && proc_get_status($this->process)['running'];
    }

    public function complete(): ExecutionCompleted
    {
        $successful = is_resource($this->process) && proc_close($this->process) === 0;

        return new Execution(output: (string)file_get_contents($this->path), successful: $successful);
    }
}
