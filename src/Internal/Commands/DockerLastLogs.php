<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Commands;

use TinyBlocks\DockerContainer\DockerCommand;
use TinyBlocks\DockerContainer\Internal\Containers\ContainerId;

final readonly class DockerLastLogs implements DockerCommand
{
    private const string LINES = '100';

    private function __construct(private ContainerId $id)
    {
    }

    public static function from(ContainerId $id): DockerLastLogs
    {
        return new DockerLastLogs(id: $id);
    }

    public function toArguments(): array
    {
        return ['docker', 'logs', '--tail', self::LINES, $this->id->value];
    }
}
