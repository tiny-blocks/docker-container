<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers;

use Throwable;
use TinyBlocks\Collection\Collection;

final readonly class CreatedContainer
{
    /**
     * @param Collection<NetworkCreation> $networkCreations
     */
    public function __construct(public ContainerId $id, private Collection $networkCreations)
    {
    }

    public function causeOf(Throwable $failure): Throwable
    {
        return $this->networkCreations->reduce(
            accumulator: static fn(Throwable $cause, NetworkCreation $creation) => $creation->causeOf(failure: $cause),
            initial: $failure
        );
    }
}
