<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Client;

final readonly class CommandText
{
    private const array REDACTIONS = [
        '/^([^\s=\-][^\s=]*)=.*$/Ds'                                                          => '$1=***',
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

        return implode(' ', array_map('escapeshellarg', $redacted));
    }
}
