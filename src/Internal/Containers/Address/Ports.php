<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers\Address;

use TinyBlocks\Collection\Collection;
use TinyBlocks\Collection\KeyPreservation;
use TinyBlocks\DockerContainer\Internal\Containers\HostEnvironment;
use TinyBlocks\DockerContainer\MappedPorts;
use TinyBlocks\DockerContainer\Ports as ContainerPorts;

final readonly class Ports implements ContainerPorts, MappedPorts
{
    private function __construct(private array $exposedPorts, private PublishedPorts $publishedPorts)
    {
    }

    public static function from(array $exposedPorts, array $portBindings): Ports
    {
        return new Ports(
            exposedPorts: Collection::createFrom(elements: array_keys($exposedPorts))
                ->map(transformations: static fn(string $port): int => (int)explode('/', $port)[0])
                ->filter(predicates: static fn(int $port): bool => $port !== 0)
                ->toArray(keyPreservation: KeyPreservation::DISCARD),
            publishedPorts: PublishedPorts::fromBindings(portBindings: $portBindings)
        );
    }

    public function hostPorts(): array
    {
        return $this->publishedPorts->onHost();
    }

    public function hostPortOf(int $portOnContainer): ?int
    {
        return $this->publishedPorts->hostPortOf(portOnContainer: $portOnContainer);
    }

    public function exposedPorts(): array
    {
        return $this->exposedPorts;
    }

    public function firstHostPort(): ?int
    {
        return $this->publishedPorts->first()?->portOnHost;
    }

    public function connectionPortOf(int $portOnContainer): ?int
    {
        return HostEnvironment::isInsideDocker()
            ? $portOnContainer
            : $this->hostPortOf(portOnContainer: $portOnContainer);
    }

    public function firstExposedPort(): ?int
    {
        return ($this->exposedPorts[0] ?? null);
    }

    public function getPortForConnection(): ?int
    {
        return HostEnvironment::isInsideDocker()
            ? $this->firstExposedPort()
            : $this->firstHostPort();
    }
}
