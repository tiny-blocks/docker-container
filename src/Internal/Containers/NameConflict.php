<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers;

use TinyBlocks\DockerContainer\Exceptions\DockerCommandExecutionFailed;
use TinyBlocks\DockerContainer\Internal\Waits\PollInterval;
use TinyBlocks\Time\Deadline;
use TinyBlocks\Time\Duration;
use TinyBlocks\Time\Elapsed;
use TinyBlocks\Time\SystemMonotonicClock;

final readonly class NameConflict
{
    private const int TIMEOUT_IN_SECONDS = 30;

    private function __construct(private Name $name, private ContainerLookup $lookup, private Deadline $deadline)
    {
    }

    public static function begin(Name $name, ContainerLookup $lookup): NameConflict
    {
        $limit = Elapsed::fromDuration(duration: Duration::fromSeconds(seconds: self::TIMEOUT_IN_SECONDS));

        return new NameConflict(
            name: $name,
            lookup: $lookup,
            deadline: Deadline::after(clock: new SystemMonotonicClock(), limit: $limit)
        );
    }

    public function winnerAfter(DockerCommandExecutionFailed $failure): ?Started
    {
        $winner = $this->lookup->byName(name: $this->name);

        if (!is_null($winner)) {
            return $winner;
        }

        if (!$this->name->isTakenAccordingTo(reason: $failure->getMessage()) || $this->deadline->hasPassed()) {
            throw $failure;
        }

        PollInterval::BETWEEN_CHECKS->pause();

        return null;
    }
}
