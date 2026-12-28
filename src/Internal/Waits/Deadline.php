<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Waits;

use TinyBlocks\Time\Duration;

final readonly class Deadline
{
    private const int NANOSECONDS_PER_SECOND = 1_000_000_000;
    private const int INTERVAL_IN_MICROSECONDS = 250_000;

    private function __construct(private float|int $nanoseconds)
    {
    }

    public static function after(Duration $timeout): Deadline
    {
        return new Deadline(nanoseconds: (hrtime(true) + ($timeout->toSeconds() * self::NANOSECONDS_PER_SECOND)));
    }

    public function pause(): void
    {
        usleep(self::INTERVAL_IN_MICROSECONDS);
    }

    public function hasPassed(): bool
    {
        return hrtime(true) >= $this->nanoseconds;
    }
}
