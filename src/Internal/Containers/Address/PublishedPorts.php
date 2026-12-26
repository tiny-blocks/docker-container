<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers\Address;

use TinyBlocks\Collection\Collection;
use TinyBlocks\Collection\KeyPreservation;

/**
 * @extends Collection<PublishedPort>
 */
final class PublishedPorts extends Collection
{
    public static function fromBindings(array $portBindings): PublishedPorts
    {
        $ports = Collection::createFrom(elements: array_keys($portBindings))
            ->map(transformations: static fn(string $portOnContainer): array => array_map(
                static fn(array $binding): PublishedPort => PublishedPort::from(
                    binding: $binding,
                    portOnContainer: $portOnContainer
                ),
                ($portBindings[$portOnContainer] ?? [])
            ))
            ->flatten()
            ->filter(predicates: static fn(PublishedPort $port): bool => $port->isAssigned());

        return PublishedPorts::createFrom(elements: $ports);
    }

    public function onHost(): array
    {
        $ports = $this
            ->map(transformations: static fn(PublishedPort $port): int => $port->portOnHost)
            ->toArray(keyPreservation: KeyPreservation::DISCARD);

        return array_values(array_unique($ports));
    }

    public function hostPortOf(int $portOnContainer): ?int
    {
        $mapped = $this->filter(
            predicates: static fn(PublishedPort $port): bool => $port->maps(portOnContainer: $portOnContainer)
        );
        $reachable = $mapped->findBy(predicates: static fn(PublishedPort $port): bool => $port->isIpv4());

        return ($reachable ?? $mapped->first())?->portOnHost;
    }
}
