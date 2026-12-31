<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers\Drivers\Flyway;

use TinyBlocks\DockerContainer\MySQLDockerContainer;

final readonly class FlywaySource
{
    private function __construct(private ?MySQLDockerContainer $container)
    {
    }

    public static function from(MySQLDockerContainer $container): FlywaySource
    {
        return new FlywaySource(container: $container);
    }

    public static function none(): FlywaySource
    {
        return new FlywaySource(container: null);
    }

    public function run(): ?RunningSource
    {
        return is_null($this->container) ? null : RunningSource::from(container: $this->container->runIfNotExists());
    }
}
