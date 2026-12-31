<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Waits;

use TinyBlocks\Time\SystemSleeper;

enum PollInterval: int
{
    case BETWEEN_CHECKS = 250_000;

    public function pause(): void
    {
        SystemSleeper::create()->sleep(microseconds: $this->value);
    }
}
