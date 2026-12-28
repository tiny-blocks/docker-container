<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers;

use TinyBlocks\Collection\Collection;
use TinyBlocks\DockerContainer\DockerClient;
use TinyBlocks\DockerContainer\Exceptions\DockerCommandExecutionFailed;
use TinyBlocks\DockerContainer\Internal\Client\StrictExecutor;
use TinyBlocks\DockerContainer\Internal\Commands\DockerCopy;
use TinyBlocks\DockerContainer\Internal\Commands\DockerCreate;
use TinyBlocks\DockerContainer\Internal\Containers\Definitions\ContainerDefinition;
use TinyBlocks\DockerContainer\Internal\Containers\Definitions\CopyInstruction;
use TinyBlocks\DockerContainer\Internal\Containers\Definitions\Network;

final readonly class ContainerLauncher
{
    public function __construct(private DockerClient $client)
    {
    }

    public function start(array $commands, ContainerDefinition $definition): ContainerId
    {
        $attempt = new ContainerStartAttempt(client: $this->client);
        $attempts = $definition->startAttempts();

        do {
            $attempts = $attempts->afterOne();
            $container = $this->create(commands: $commands, definition: $definition);
            $failure = $attempt->failureOf(id: $container->id);
        } while (!is_null($failure) && $attempts->areLeft());

        if (!is_null($failure)) {
            throw $container->causeOf(failure: $failure);
        }

        return $container->id;
    }

    public function create(array $commands, ContainerDefinition $definition): CreatedContainer
    {
        new ContainerReaper(client: $this->client)->watch(definition: $definition);

        $provisioner = new NetworkProvisioner(client: $this->client);
        $networkCreations = $definition->networks->reduce(
            accumulator: static fn(Collection $creations, Network $network) => $creations->add(
                $provisioner->provision(network: $network)
            ),
            initial: Collection::createFromEmpty()
        );

        $leftovers = new LeftoverContainers(client: $this->client);
        $executor = new StrictExecutor(client: $this->client);
        $dockerCreate = DockerCreate::from(commands: $commands, definition: $definition);

        try {
            $id = ContainerId::from(value: $executor->executeWithTimeout(command: $dockerCreate)->getOutput());
        } catch (DockerCommandExecutionFailed $failure) {
            $leftovers->removeNeverStarted(name: $definition->name);

            throw $failure;
        }

        try {
            $definition->copyInstructions->each(
                actions: static function (CopyInstruction $instruction) use ($id, $executor): void {
                    $executor->execute(command: DockerCopy::from(id: $id, instruction: $instruction));
                }
            );
        } catch (DockerCommandExecutionFailed $failure) {
            $leftovers->remove(id: $id);

            throw $failure;
        }

        return new CreatedContainer(id: $id, networkCreations: $networkCreations);
    }
}
