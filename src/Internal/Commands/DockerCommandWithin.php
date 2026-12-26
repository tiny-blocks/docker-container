<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Commands;

use TinyBlocks\DockerContainer\DockerCommand;
use TinyBlocks\DockerContainer\DockerCommandWithTimeout;
use TinyBlocks\Time\Duration;

final readonly class DockerCommandWithin implements DockerCommandWithTimeout
{
    private function __construct(private DockerCommand $command, private Duration $timeout)
    {
    }

    public static function from(DockerCommand $command, Duration $timeout): DockerCommandWithin
    {
        return new DockerCommandWithin(command: $command, timeout: $timeout);
    }

    public function timeout(): Duration
    {
        return $this->timeout;
    }

    public function toArguments(): array
    {
        return $this->command->toArguments();
    }
}
