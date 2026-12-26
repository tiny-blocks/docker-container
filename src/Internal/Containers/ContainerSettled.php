<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers;

use TinyBlocks\DockerContainer\Waits\Conditions\ContainerReady;

final readonly class ContainerSettled implements ContainerReady
{
    private function __construct(private Name $name, private ContainerLookup $lookup)
    {
    }

    public static function from(Name $name, ContainerLookup $lookup): ContainerSettled
    {
        return new ContainerSettled(name: $name, lookup: $lookup);
    }

    public function isReady(): bool
    {
        return $this->lookup->hasSettled(name: $this->name);
    }
}
