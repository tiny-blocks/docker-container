<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers;

enum StartAttempts: int
{
    case NONE = 0;
    case ONCE = 1;
    case TWICE = 2;

    public function areLeft(): bool
    {
        return $this !== StartAttempts::NONE;
    }

    public function afterOne(): StartAttempts
    {
        return StartAttempts::from($this->value - 1);
    }
}
