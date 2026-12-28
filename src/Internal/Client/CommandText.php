<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Client;

final readonly class CommandText
{
    private const array ESCAPES = ["'" => "'\\''", "\0" => '\0'];
    private const array REDACTIONS = [
        '/^((?:--[^\s=]++=)?[^\s=\-][^\s=]*)=.*$/Ds'                                      => '$1=***',
        '/(IDENTIFIED\s++(?:WITH\s++\S++\s++)?BY\s++)\'(?:[^\'\\\\]++|\\\\.|\'\')*+\'/is' => '$1\'***\''
    ];

    private function __construct(private array $arguments)
    {
    }

    public static function from(array $arguments): CommandText
    {
        return new CommandText(arguments: $arguments);
    }

    public function toString(): string
    {
        $redacted = preg_replace(array_keys(self::REDACTIONS), array_values(self::REDACTIONS), $this->arguments);
        $template = "'%s'";
        $quoted = array_map(
            static fn(string $argument): string => sprintf($template, strtr($argument, self::ESCAPES)),
            $redacted
        );
        $printable = htmlspecialchars(implode(' ', $quoted), (ENT_NOQUOTES | ENT_SUBSTITUTE), 'UTF-8');

        return htmlspecialchars_decode($printable, ENT_NOQUOTES);
    }
}
