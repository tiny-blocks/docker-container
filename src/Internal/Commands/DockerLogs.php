<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Commands;

use TinyBlocks\DockerContainer\DockerCommand;
use TinyBlocks\DockerContainer\Internal\Containers\ContainerId;

final readonly class DockerLogs implements DockerCommand
{
    private function __construct(private ContainerId $id)
    {
    }

    public static function from(ContainerId $id): DockerLogs
    {
        return new DockerLogs(id: $id);
    }

    public function toArguments(): array
    {
        return ['docker', 'logs', $this->id->value];
    }
}
