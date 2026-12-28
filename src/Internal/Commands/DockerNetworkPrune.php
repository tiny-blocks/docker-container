<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Commands;

use TinyBlocks\DockerContainer\DockerCommand;
use TinyBlocks\DockerContainer\Internal\Containers\Label;

final readonly class DockerNetworkPrune implements DockerCommand
{
    public function toArguments(): array
    {
        return ['docker', 'network', 'prune', '--force', '--filter', Label::RUN->filter()];
    }
}
