<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Waits;

use TinyBlocks\Time\Duration;

final readonly class Deadline
{
    private const int NANOSECONDS_PER_SECOND = 1_000_000_000;
    private const int MAXIMUM_LIMIT_IN_SECONDS = 1_000_000_000;
    private const int MINIMUM_LIMIT_IN_SECONDS = 1;

    private function __construct(private float|int $nanoseconds)
    {
    }

    public static function after(Duration $timeout): Deadline
    {
        return new Deadline(nanoseconds: (hrtime(true) + ($timeout->toSeconds() * self::NANOSECONDS_PER_SECOND)));
    }

    public function limit(Duration $timeout): Duration
    {
        $left = ceil(($this->nanoseconds - hrtime(true)) / self::NANOSECONDS_PER_SECOND);
        $seconds = (int)min(self::MAXIMUM_LIMIT_IN_SECONDS, max(self::MINIMUM_LIMIT_IN_SECONDS, $left));
        $limit = Duration::fromSeconds(seconds: $seconds);

        return $timeout->isZero() || $timeout->isGreaterThan(other: $limit) ? $limit : $timeout;
    }

    public function earliest(?Deadline $other): Deadline
    {
        return new Deadline(nanoseconds: min($this->nanoseconds, ($other->nanoseconds ?? $this->nanoseconds)));
    }

    public function hasPassed(): bool
    {
        return hrtime(true) >= $this->nanoseconds;
    }
}
