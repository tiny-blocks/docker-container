<?php

declare(strict_types=1);

namespace TinyBlocks\Time;

use Test\TinyBlocks\DockerContainer\Unit\ClockMock;

use function hrtime as monotonicTime;
use function sleep as pauseSeconds;
use function usleep as pause;

function hrtime(bool $asNumber): float|int
{
    if ($asNumber && ClockMock::isFrozen()) {
        return ClockMock::nanoseconds();
    }

    return monotonicTime(true);
}

function sleep(int $seconds): int
{
    if (ClockMock::isFrozen()) {
        ClockMock::sleepFor(microseconds: ($seconds * 1_000_000));

        return 0;
    }

    return pauseSeconds($seconds);
}

function usleep(int $microseconds): void
{
    if (ClockMock::isFrozen()) {
        ClockMock::sleepFor(microseconds: $microseconds);

        return;
    }

    pause($microseconds);
}
