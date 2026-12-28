<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers;

enum Origin: string
{
    case REUSED = 'reused';
    case CREATED = 'created';

    public function isReused(): bool
    {
        return $this === Origin::REUSED;
    }
}
