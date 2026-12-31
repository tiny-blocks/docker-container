<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Waits;

use TinyBlocks\DockerContainer\Exceptions\DockerCommandExecutionFailed;
use TinyBlocks\DockerContainer\Internal\Client\CommandLineDockerClient;
use TinyBlocks\DockerContainer\Internal\Client\LogReadingClient;
use TinyBlocks\DockerContainer\Internal\Client\TimeBoundClient;
use TinyBlocks\DockerContainer\Waits\Conditions\ContainerReady;
use TinyBlocks\Time\Deadline;
use TinyBlocks\Time\Duration;

final class TimedCheck implements ContainerReady
{
    private const int LONGEST_LIMIT_IN_SECONDS = 1_000_000_000;
    private const int SHORTEST_LIMIT_IN_SECONDS = 1;

    private static ?Deadline $inProgress = null;

    public function __construct(private readonly Deadline $deadline, private readonly ContainerReady $condition)
    {
    }

    public static function bind(LogReadingClient $client): LogReadingClient
    {
        $timeout = Duration::fromSeconds(seconds: CommandLineDockerClient::DEFAULT_TIMEOUT_IN_SECONDS);

        return is_null(TimedCheck::$inProgress)
            ? $client
            : new TimeBoundClient(client: $client, timeout: TimedCheck::limit(timeout: $timeout));
    }

    public static function limit(Duration $timeout): Duration
    {
        if (is_null(TimedCheck::$inProgress)) {
            return $timeout;
        }

        $left = TimedCheck::$inProgress->remaining()->toDuration()->toSeconds();
        $seconds = min(self::LONGEST_LIMIT_IN_SECONDS, max(self::SHORTEST_LIMIT_IN_SECONDS, $left));
        $limit = Duration::fromSeconds(seconds: $seconds);

        return $timeout->isZero() || $timeout->isGreaterThan(other: $limit) ? $limit : $timeout;
    }

    public function isReady(): bool
    {
        $outer = TimedCheck::$inProgress;
        TimedCheck::$inProgress = is_null($outer) ? $this->deadline : $this->deadline->earliest(other: $outer);

        try {
            return $this->condition->isReady();
        } catch (DockerCommandExecutionFailed $failure) {
            return !$this->deadline->hasPassed() ? throw $failure : false;
        } finally {
            TimedCheck::$inProgress = $outer;
        }
    }
}
