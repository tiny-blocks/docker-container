<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Commands;

use TinyBlocks\DockerContainer\DockerCommand;
use TinyBlocks\DockerContainer\Internal\Containers\ContainerId;

final readonly class DockerLogsFollowed implements DockerCommand
{
    private function __construct(private ContainerId $id)
    {
    }

    public static function from(ContainerId $id): DockerLogsFollowed
    {
        return new DockerLogsFollowed(id: $id);
    }

    public function toArguments(): array
    {
        return ['docker', 'logs', '--follow', $this->id->value];
    }
}
