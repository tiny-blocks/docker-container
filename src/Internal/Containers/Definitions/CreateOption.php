<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers\Definitions;

final readonly class CreateOption implements ContainerOption
{
    private function __construct(private string $name, private string $value)
    {
    }

    public static function from(string $name, string $value): CreateOption
    {
        return new CreateOption(name: $name, value: $value);
    }

    public function toArguments(): array
    {
        $template = '--%s=%s';

        return [sprintf($template, $this->name, $this->value)];
    }
}
