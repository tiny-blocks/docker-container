<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers\Definitions;

use TinyBlocks\Collection\Collection;
use TinyBlocks\Collection\KeyPreservation;
use TinyBlocks\DockerContainer\Internal\Containers\Image;
use TinyBlocks\DockerContainer\Internal\Containers\Name;
use TinyBlocks\DockerContainer\Internal\Containers\StartAttempts;
use TinyBlocks\Time\Duration;

final readonly class ContainerDefinition
{
    private const int DEFAULT_PULL_TIMEOUT_IN_SECONDS = 300;

    /**
     * @param Collection<Network> $networks
     * @param Collection<Entrypoint> $entrypoint
     * @param Collection<TmpfsMount> $tmpfsMounts
     * @param Collection<PortMapping> $portMappings
     * @param Collection<CreateOption> $createOptions
     * @param Collection<VolumeMapping> $volumeMappings
     * @param Collection<CopyInstruction> $copyInstructions
     * @param Collection<EnvironmentVariable> $environmentVariables
     */
    private function __construct(
        public Name $name,
        public ContainerUser $user,
        public Image $image,
        public Collection $networks,
        public Collection $entrypoint,
        public Duration $pullTimeout,
        public Collection $tmpfsMounts,
        public Collection $portMappings,
        public Collection $createOptions,
        public Collection $volumeMappings,
        public Collection $copyInstructions,
        public Collection $environmentVariables,
        public Removal $removal = Removal::AUTOMATIC
    ) {
    }

    public static function create(string $image): ContainerDefinition
    {
        return new ContainerDefinition(
            name: Name::generated(),
            user: ContainerUser::ROOT,
            image: Image::from(image: $image),
            networks: Collection::createFromEmpty(),
            entrypoint: Collection::createFromEmpty(),
            pullTimeout: Duration::fromSeconds(seconds: self::DEFAULT_PULL_TIMEOUT_IN_SECONDS),
            tmpfsMounts: Collection::createFromEmpty(),
            portMappings: Collection::createFromEmpty(),
            createOptions: Collection::createFromEmpty(),
            volumeMappings: Collection::createFromEmpty(),
            copyInstructions: Collection::createFromEmpty(),
            environmentVariables: Collection::createFromEmpty()
        );
    }

    public function withName(string $name): ContainerDefinition
    {
        return clone($this, ['name' => Name::from(value: $name)]);
    }

    public function toArguments(): array
    {
        return $this->entrypoint
            ->merge(other: $this->portMappings)
            ->merge(other: $this->networks)
            ->merge(other: $this->volumeMappings)
            ->merge(other: $this->tmpfsMounts)
            ->merge(other: Collection::createFrom(elements: [$this->removal]))
            ->merge(other: $this->environmentVariables)
            ->map(transformations: static fn(ContainerOption $option): array => $option->toArguments())
            ->flatten()
            ->toArray(keyPreservation: KeyPreservation::DISCARD);
    }

    public function withNetwork(string $name): ContainerDefinition
    {
        return clone($this, ['networks' => Collection::createFrom(elements: [Network::from(name: $name)])]);
    }

    public function startAttempts(): StartAttempts
    {
        return $this->networks->isEmpty() ? StartAttempts::ONCE : StartAttempts::TWICE;
    }

    public function withImageUser(): ContainerDefinition
    {
        return clone($this, ['user' => ContainerUser::IMAGE]);
    }

    public function withEntrypoint(string $executable): ContainerDefinition
    {
        return clone($this, [
            'entrypoint' => Collection::createFrom(elements: [Entrypoint::from(executable: $executable)])
        ]);
    }

    public function withTmpfsMount(string $pathOnContainer): ContainerDefinition
    {
        return clone($this, [
            'tmpfsMounts' => $this->tmpfsMounts->add(TmpfsMount::from(pathOnContainer: $pathOnContainer))
        ]);
    }

    public function withPortMapping(int $portOnHost, int $portOnContainer): ContainerDefinition
    {
        return clone($this, [
            'portMappings' => $this->portMappings->add(
                PortMapping::from(portOnHost: $portOnHost, portOnContainer: $portOnContainer)
            )
        ]);
    }

    public function withPullTimeout(Duration $timeout): ContainerDefinition
    {
        return clone($this, ['pullTimeout' => $timeout]);
    }

    public function withCreateOption(string $name, string $value): ContainerDefinition
    {
        return clone($this, [
            'createOptions' => $this->createOptions->add(CreateOption::from(name: $name, value: $value))
        ]);
    }

    public function withVolumeMapping(string $pathOnHost, string $pathOnContainer): ContainerDefinition
    {
        return clone($this, [
            'volumeMappings' => $this->volumeMappings->add(
                VolumeMapping::from(pathOnHost: $pathOnHost, pathOnContainer: $pathOnContainer)
            )
        ]);
    }

    public function withoutAutoRemove(): ContainerDefinition
    {
        return clone($this, ['removal' => Removal::MANUAL]);
    }

    public function withCopyInstruction(string $pathOnHost, string $pathOnContainer): ContainerDefinition
    {
        return clone($this, [
            'copyInstructions' => $this->copyInstructions->add(
                CopyInstruction::from(pathOnHost: $pathOnHost, pathOnContainer: $pathOnContainer)
            )
        ]);
    }

    public function toOverridableArguments(): array
    {
        return [
            ...$this->user->toArguments(),
            ...$this->createOptions
                ->map(transformations: static fn(CreateOption $option): array => $option->toArguments())
                ->flatten()
                ->toArray(keyPreservation: KeyPreservation::DISCARD)
        ];
    }

    public function withEnvironmentVariable(string $key, string $value): ContainerDefinition
    {
        return clone($this, [
            'environmentVariables' => $this->environmentVariables->add(
                EnvironmentVariable::from(key: $key, value: $value)
            )
        ]);
    }
}
