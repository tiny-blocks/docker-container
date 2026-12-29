<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Waits;

use TinyBlocks\DockerContainer\Exceptions\DockerCommandExecutionFailed;
use TinyBlocks\DockerContainer\Internal\Client\CommandLineDockerClient;
use TinyBlocks\DockerContainer\Internal\Client\LogReadingClient;
use TinyBlocks\DockerContainer\Internal\Client\TimeBoundClient;
use TinyBlocks\DockerContainer\Waits\Conditions\ContainerReady;
use TinyBlocks\Time\Duration;

final class TimedCheck implements ContainerReady
{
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
        return (TimedCheck::$inProgress?->limit(timeout: $timeout) ?? $timeout);
    }

    public function isReady(): bool
    {
        $outer = TimedCheck::$inProgress;
        TimedCheck::$inProgress = $this->deadline->earliest(other: $outer);

        try {
            return $this->condition->isReady();
        } catch (DockerCommandExecutionFailed $failure) {
            return !$this->deadline->hasPassed() ? throw $failure : false;
        } finally {
            TimedCheck::$inProgress = $outer;
        }
    }
}
