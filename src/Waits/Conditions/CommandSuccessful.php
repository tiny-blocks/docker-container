<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Waits\Conditions;

use TinyBlocks\DockerContainer\InspectableContainer;

/**
 * Condition that holds once a command run inside the container exits with status zero.
 */
final readonly class CommandSuccessful implements ContainerCondition
{
    private function __construct(private array $commands)
    {
    }

    /**
     * Creates a CommandSuccessful from the command to run inside the container.
     *
     * @param array<int, string> $commands The command and its arguments (e.g., ["redis-cli", "ping"]).
     * @return CommandSuccessful The created condition.
     */
    public static function running(array $commands): CommandSuccessful
    {
        return new CommandSuccessful(commands: $commands);
    }

    public function isSatisfiedBy(InspectableContainer $container): bool
    {
        return $container->executeAfterStarted(commands: $this->commands)->isSuccessful();
    }
}
