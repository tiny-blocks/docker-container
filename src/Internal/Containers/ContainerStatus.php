<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers;

enum ContainerStatus: string
{
    private const string NOT_FOUND = '/no such (container|object)/i';

    case DEAD = 'dead';
    case ABSENT = 'absent';
    case EXITED = 'exited';
    case PAUSED = 'paused';
    case CREATED = 'created';
    case RUNNING = 'running';
    case UNKNOWN = 'unknown';
    case REMOVING = 'removing';
    case RESTARTING = 'restarting';

    public static function fromState(string $state): ContainerStatus
    {
        return (ContainerStatus::tryFrom($state) ?? ContainerStatus::UNKNOWN);
    }

    public static function fromFailure(string $output): ContainerStatus
    {
        return preg_match(self::NOT_FOUND, $output) === 1 ? ContainerStatus::ABSENT : ContainerStatus::UNKNOWN;
    }

    public function isRunning(): bool
    {
        return $this === ContainerStatus::RUNNING;
    }

    public function hasStopped(): bool
    {
        return match ($this) {
            self::DEAD, self::ABSENT, self::EXITED, self::REMOVING => true,
            default                                                => false
        };
    }

    public function isReusable(): bool
    {
        return match ($this) {
            self::RUNNING, self::UNKNOWN => true,
            default                      => false
        };
    }

    public function isTransient(): bool
    {
        return match ($this) {
            self::CREATED, self::REMOVING, self::RESTARTING => true,
            default                                         => false
        };
    }

    public function wasNeverStarted(): bool
    {
        return $this === ContainerStatus::CREATED;
    }
}
