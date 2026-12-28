<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers\Drivers\MySQL;

final readonly class SqlIdentifier
{
    private const array ESCAPES = ['`' => '``'];
    private const array PATTERN_ESCAPES = ['`' => '``', '_' => '\_', '%' => '\%'];

    private function __construct(private string $value)
    {
    }

    public static function from(string $value): SqlIdentifier
    {
        return new SqlIdentifier(value: $value);
    }

    public function toString(): string
    {
        $template = '`%s`';

        return sprintf($template, strtr($this->value, self::ESCAPES));
    }

    public function toPattern(): string
    {
        $template = '`%s`';

        return sprintf($template, strtr($this->value, self::PATTERN_ESCAPES));
    }
}
