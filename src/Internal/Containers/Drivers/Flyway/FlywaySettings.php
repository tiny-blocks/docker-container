<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers\Drivers\Flyway;

use TinyBlocks\DockerContainer\Internal\Containers\Definitions\ContainerDefinition;
use TinyBlocks\DockerContainer\MySQLDockerContainer;

final readonly class FlywaySettings
{
    public const string MIGRATIONS_ON_CONTAINER = '/flyway/migrations';

    private const string LOCATION = 'filesystem:%s';
    private const array DEFAULT_SETTINGS = ['JAVA_ARGS' => '-XX:TieredStopAtLevel=1 -XX:+UseSerialGC'];
    private const array SCHEMA_SETTINGS = [
        'FLYWAY_URL'            => true,
        'FLYWAY_CREATE_SCHEMAS' => true,
        'FLYWAY_DEFAULT_SCHEMA' => true
    ];

    private function __construct(
        private FlywaySource $source,
        private Migrations $migrations,
        private array $settings = []
    ) {
    }

    public static function create(): FlywaySettings
    {
        return new FlywaySettings(source: FlywaySource::none(), migrations: Migrations::none());
    }

    public function with(string $key, string $value): FlywaySettings
    {
        return clone($this, ['settings' => [...$this->settings, $key => $value]]);
    }

    public function applyTo(ContainerDefinition $definition): ContainerDefinition
    {
        return $this->applyWith(source: $this->runSource(), definition: $definition);
    }

    public function applyWith(?RunningSource $source, ContainerDefinition $definition): ContainerDefinition
    {
        $settings = [...self::DEFAULT_SETTINGS, ...($source?->toSettings() ?? []), ...$this->settings];

        return array_reduce(
            array_keys($settings),
            static fn(ContainerDefinition $definition, string $key): ContainerDefinition => $definition
                ->withEnvironmentVariable(key: $key, value: $settings[$key]),
            $definition
        );
    }

    public function runSource(): ?RunningSource
    {
        return $this->source->run();
    }

    public function withSource(MySQLDockerContainer $source): FlywaySettings
    {
        return clone($this, ['source' => FlywaySource::from(container: $source)]);
    }

    public function withMigrations(string $pathOnHost): FlywaySettings
    {
        $settings = $this->with(
            key: 'FLYWAY_LOCATIONS',
            value: sprintf(self::LOCATION, self::MIGRATIONS_ON_CONTAINER)
        );

        return clone($settings, ['migrations' => Migrations::at(pathOnHost: $pathOnHost)]);
    }

    public function historyTable(): string
    {
        return ($this->settings['FLYWAY_TABLE'] ?? RunningSource::HISTORY_TABLE);
    }

    public function ignoreTheSchema(): bool
    {
        $location = sprintf(self::LOCATION, self::MIGRATIONS_ON_CONTAINER);

        return ($this->settings['FLYWAY_LOCATIONS'] ?? null) === $location
            && array_intersect_key($this->settings, self::SCHEMA_SETTINGS) === []
            && $this->migrations->ignoreTheSchema();
    }
}
