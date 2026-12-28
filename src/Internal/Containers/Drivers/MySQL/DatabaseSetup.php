<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers\Drivers\MySQL;

use Throwable;
use TinyBlocks\Collection\Collection;
use TinyBlocks\DockerContainer\ContainerStarted;
use TinyBlocks\DockerContainer\Exceptions\DockerCommandExecutionFailed;
use TinyBlocks\DockerContainer\Internal\Client\CommandText;

final readonly class DatabaseSetup
{
    private const string GRANT_ALL = "GRANT ALL PRIVILEGES ON *.* TO 'root'@%s WITH GRANT OPTION;";
    private const string CREATE_ROOT = "CREATE USER IF NOT EXISTS 'root'@%s IDENTIFIED BY %s;";
    private const string CREATE_USER = "CREATE USER IF NOT EXISTS %s@'%%' IDENTIFIED BY %s;";
    private const string ROOT_PASSWORD = 'MYSQL_PWD=%s';
    private const string GRANT_DATABASE = "GRANT ALL ON %s.* TO %s@'%%';";
    private const string CREATE_DATABASE = 'CREATE DATABASE IF NOT EXISTS %s;';
    private const string FLUSH_PRIVILEGES = 'FLUSH PRIVILEGES;';

    /**
     * @param Collection<string> $statements
     */
    private function __construct(private Collection $statements, private string $rootPassword)
    {
    }

    public static function asRoot(string $password): DatabaseSetup
    {
        return new DatabaseSetup(statements: Collection::createFromEmpty(), rootPassword: $password);
    }

    public function applyTo(ContainerStarted $containerStarted): void
    {
        if ($this->statements->isEmpty()) {
            return;
        }

        $commands = $this->toCommands(endpoint: ServerEndpoint::SOCKET);
        $execution = $containerStarted->executeAfterStarted(commands: $commands);

        if (!$execution->isSuccessful()) {
            throw DockerCommandExecutionFailed::from(
                reason: $execution->getOutput(),
                command: CommandText::from(arguments: $commands)->toString()
            );
        }
    }

    public function withUser(string $user, string $database, string $password): DatabaseSetup
    {
        $account = SqlLiteral::from(value: $user)->toString();

        return clone($this, [
            'statements' => $this->statements->add(
                sprintf(self::CREATE_USER, $account, SqlLiteral::from(value: $password)->toString()),
                sprintf(self::GRANT_DATABASE, SqlIdentifier::from(value: $database)->toPattern(), $account)
            )
        ]);
    }

    public function toCommands(ServerEndpoint $endpoint): array
    {
        return [
            'env',
            sprintf(self::ROOT_PASSWORD, $this->rootPassword),
            'mysql',
            '-uroot',
            ...$endpoint->toArguments(),
            '-e',
            $this->statements->add(self::FLUSH_PRIVILEGES)->joinToString(separator: ' ')
        ];
    }

    public function withDatabase(string $name): DatabaseSetup
    {
        $statement = sprintf(self::CREATE_DATABASE, SqlIdentifier::from(value: $name)->toString());

        return clone($this, ['statements' => $this->statements->add($statement)]);
    }

    public function withRootFrom(string $host): DatabaseSetup
    {
        $location = SqlLiteral::from(value: $host)->toString();

        return clone($this, [
            'statements' => $this->statements->add(
                sprintf(self::CREATE_ROOT, $location, SqlLiteral::from(value: $this->rootPassword)->toString()),
                sprintf(self::GRANT_ALL, $location)
            )
        ]);
    }

    public function appliesOverNetworkTo(ContainerStarted $containerStarted): bool
    {
        if ($this->statements->isEmpty()) {
            return false;
        }

        try {
            return $containerStarted
                ->executeAfterStarted(commands: $this->toCommands(endpoint: ServerEndpoint::NETWORK))
                ->isSuccessful();
        } catch (Throwable) {
            return false;
        }
    }
}
