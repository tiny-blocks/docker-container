<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Client;

final readonly class OutputTail
{
    private const int LINES = 20;

    private function __construct(private string $output)
    {
    }

    public static function from(string $output): OutputTail
    {
        return new OutputTail(output: $output);
    }

    public function toString(): string
    {
        return implode("\n", array_slice(explode("\n", trim($this->output)), -self::LINES));
    }
}
