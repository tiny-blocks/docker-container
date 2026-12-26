<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Waits\Conditions;

use TinyBlocks\DockerContainer\InspectableContainer;

/**
 * Condition that holds once the logs of the container carry a message.
 */
final readonly class LogMessageWritten implements ContainerCondition
{
    private function __construct(private string $pattern)
    {
    }

    /**
     * Creates a LogMessageWritten from a regular expression the logs must match.
     *
     * <p>It suits a message that must appear more than once, as in <code>/(ready.*){2}/s</code>.</p>
     *
     * @param string $pattern The regular expression, delimiters included.
     * @return LogMessageWritten The created condition.
     */
    public static function matching(string $pattern): LogMessageWritten
    {
        return new LogMessageWritten(pattern: $pattern);
    }

    /**
     * Creates a LogMessageWritten from a text the logs must contain.
     *
     * @param string $message The text, compared with its letter case.
     * @return LogMessageWritten The created condition.
     */
    public static function containing(string $message): LogMessageWritten
    {
        $template = '/%s/';

        return new LogMessageWritten(pattern: sprintf($template, preg_quote($message, '/')));
    }

    public function isSatisfiedBy(InspectableContainer $container): bool
    {
        return preg_match($this->pattern, $container->getLogs()) === 1;
    }
}
