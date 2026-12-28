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
        $output = trim($this->output);
        $length = strlen($output);
        $start = $length;

        for ($line = 0; $line < self::LINES && $start > 0; $line++) {
            $start = (int)strrpos($output, "\n", ($start - $length - 1));
        }

        return $start > 0 ? substr($output, ($start + 1)) : $output;
    }
}
