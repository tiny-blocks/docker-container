<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers;

use TinyBlocks\Ksuid\Ksuid;

final readonly class Name
{
    private function __construct(public string $value)
    {
    }

    public static function from(string $value): Name
    {
        return $value === '' ? Name::generated() : new Name(value: $value);
    }

    public static function generated(): Name
    {
        return new Name(value: Ksuid::random()->value());
    }

    public function matches(string $reported): bool
    {
        return ltrim($this->value, '/') === ltrim($reported, '/');
    }

    public function isTakenAccordingTo(string $reason): bool
    {
        $template = '%s" is already in use by';

        return str_contains($reason, sprintf($template, ltrim($this->value, '/')));
    }
}
