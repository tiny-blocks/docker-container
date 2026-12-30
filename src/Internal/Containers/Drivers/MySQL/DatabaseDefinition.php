<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers\Drivers\MySQL;

use TinyBlocks\DockerContainer\ContainerStarted;
use TinyBlocks\DockerContainer\Internal\Containers\Environment\EnvironmentVariables;

final readonly class DatabaseDefinition
{
    private const string USER = 'MYSQL_USER';
    private const string DATABASE = 'MYSQL_DATABASE';
    private const string PASSWORD = 'MYSQL_PASSWORD';
    private const string ROOT_PASSWORD = 'MYSQL_ROOT_PASSWORD';

    private function __construct(private EnvironmentVariables $variables, private array $grantedHosts)
    {
    }

    public static function create(): DatabaseDefinition
    {
        return new DatabaseDefinition(variables: EnvironmentVariables::none(), grantedHosts: []);
    }

    public function nameOn(ContainerStarted $containerStarted): string
    {
        $name = $this->variables->valueBy(key: self::DATABASE);

        return $name === '' ? $containerStarted->environmentVariables()->valueBy(key: self::DATABASE) : $name;
    }

    public function setupOn(ContainerStarted $containerStarted): DatabaseSetup
    {
        $user = $this->variables->valueBy(key: self::USER);
        $password = $this->variables->valueBy(key: self::PASSWORD);
        $database = $this->nameOn(containerStarted: $containerStarted);
        $running = $containerStarted->environmentVariables();
        $setup = DatabaseSetup::asRoot(password: $running->valueBy(key: self::ROOT_PASSWORD));

        if ($database !== '') {
            $setup = $setup->withDatabase(name: $database);
        }

        if ($user !== '' && $password !== '' && $database !== $running->valueBy(key: self::DATABASE)) {
            $setup = $setup->withUser(user: $user, database: $database, password: $password);
        }

        return array_reduce(
            $this->grantedHosts,
            static fn(DatabaseSetup $setup, string $host): DatabaseSetup => $setup->withRootFrom(host: $host),
            $setup
        );
    }

    public function withVariable(string $key, string $value): DatabaseDefinition
    {
        return clone($this, ['variables' => $this->variables->with(key: $key, value: $value)]);
    }

    public function withGrantedHosts(array $hosts): DatabaseDefinition
    {
        return clone($this, ['grantedHosts' => $hosts]);
    }
}
