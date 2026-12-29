<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Waits;

enum PollInterval: int
{
    case BETWEEN_CHECKS = 250_000;

    public function pause(): void
    {
        usleep($this->value);
    }
}
