<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers\Definitions;

enum ContainerUser: string implements ContainerOption
{
    case ROOT = 'root';
    case IMAGE = 'image';

    public function toArguments(): array
    {
        return match ($this) {
            self::ROOT  => ['--user', 'root'],
            self::IMAGE => []
        };
    }
}
