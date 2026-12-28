<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers\Drivers\MySQL;

use TinyBlocks\DockerContainer\ContainerStarted;
use TinyBlocks\DockerContainer\SharedContainer;
use TinyBlocks\DockerContainer\Waits\Conditions\MySQL\MySQLReady;
use TinyBlocks\DockerContainer\Waits\ContainerWaitForDependency;
use TinyBlocks\Time\Duration;

final readonly class MySQLStartup
{
    private const array EPHEMERAL_SERVER_ARGUMENTS = ['--skip-log-bin'];
    private const int DEFAULT_READINESS_TIMEOUT_IN_SECONDS = 60;

    private function __construct(
        private DatabaseDefinition $database,
        private Duration $readinessTimeout,
        private array $serverArguments = []
    ) {
    }

    public static function create(): MySQLStartup
    {
        return new MySQLStartup(
            database: DatabaseDefinition::create(),
            readinessTimeout: Duration::fromSeconds(seconds: self::DEFAULT_READINESS_TIMEOUT_IN_SECONDS)
        );
    }

    public function join(SharedContainer $containerStarted): void
    {
        $isComplete = $containerStarted->wasReused() && $this->database
            ->setupOn(containerStarted: $containerStarted)
            ->appliesOverNetworkTo(containerStarted: $containerStarted);

        if (!$isComplete) {
            $this->complete(containerStarted: $containerStarted);
        }
    }

    public function complete(ContainerStarted $containerStarted): void
    {
        ContainerWaitForDependency::untilReady(condition: MySQLReady::from(container: $containerStarted))
            ->withTimeout(timeout: $this->readinessTimeout)
            ->waitAfter(containerStarted: $containerStarted);

        $this->database->setupOn(containerStarted: $containerStarted)->applyTo(containerStarted: $containerStarted);
    }

    public function jdbcUrlOf(ContainerStarted $containerStarted): JdbcUrl
    {
        return JdbcUrl::from(
            database: $this->database->nameOn(containerStarted: $containerStarted),
            containerStarted: $containerStarted
        );
    }

    public function commandsFor(array $commands): array
    {
        return [...$commands, ...$this->serverArguments];
    }

    public function withVariable(string $key, string $value): MySQLStartup
    {
        return clone($this, ['database' => $this->database->withVariable(key: $key, value: $value)]);
    }

    public function withGrantedHosts(array $hosts): MySQLStartup
    {
        return clone($this, ['database' => $this->database->withGrantedHosts(hosts: $hosts)]);
    }

    public function withEphemeralStorage(): MySQLStartup
    {
        return clone($this, ['serverArguments' => self::EPHEMERAL_SERVER_ARGUMENTS]);
    }

    public function withReadinessTimeout(Duration $timeout): MySQLStartup
    {
        return clone($this, ['readinessTimeout' => $timeout]);
    }
}
