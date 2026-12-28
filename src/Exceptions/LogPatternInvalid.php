<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Exceptions;

use InvalidArgumentException;

/**
 * Raised when the logs of a container are matched against a pattern that is not a regular expression.
 */
final class LogPatternInvalid extends InvalidArgumentException
{
    public function __construct(string $pattern)
    {
        $template = 'Log pattern <%s> is not a valid regular expression. Write its delimiters too, as in </ready/>.';

        parent::__construct(message: sprintf($template, $pattern));
    }
}
