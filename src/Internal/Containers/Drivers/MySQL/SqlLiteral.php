<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers\Drivers\MySQL;

final readonly class SqlLiteral
{
    private const array ESCAPES = ['\\' => '\\\\', '\'' => '\'\''];

    private function __construct(private string $value)
    {
    }

    public static function from(string $value): SqlLiteral
    {
        return new SqlLiteral(value: $value);
    }

    public function toString(): string
    {
        $template = "'%s'";

        return sprintf($template, strtr($this->value, self::ESCAPES));
    }
}
