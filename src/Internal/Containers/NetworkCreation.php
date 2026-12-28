<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers;

use Throwable;
use TinyBlocks\DockerContainer\Exceptions\DockerCommandExecutionFailed;
use TinyBlocks\DockerContainer\ExecutionCompleted;
use TinyBlocks\DockerContainer\Internal\Commands\DockerNetworkCreate;
use TinyBlocks\DockerContainer\Internal\Containers\Definitions\Network;

final readonly class NetworkCreation
{
    private const string EXISTING_NETWORK = 'already exists';

    public function __construct(private Network $network, private ExecutionCompleted $execution)
    {
    }

    public function causeOf(Throwable $failure): Throwable
    {
        $wasRefused = !$this->execution->isSuccessful()
            && !str_contains($this->execution->getOutput(), self::EXISTING_NETWORK);

        return $wasRefused && $this->network->isMissingAccordingTo(reason: $failure->getMessage())
            ? DockerCommandExecutionFailed::fromCommand(
                command: DockerNetworkCreate::from(network: $this->network),
                execution: $this->execution
            )
            : $failure;
    }
}
