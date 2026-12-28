<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers\Drivers\MySQL;

use TinyBlocks\Collection\Collection;

final readonly class SetupCommand
{
    private const string PASSWORD = 'MYSQL_PWD=%s';
    private const string FLUSH_PRIVILEGES = 'FLUSH PRIVILEGES;';

    /**
     * @param Collection<string> $statements
     */
    private function __construct(
        private ServerEndpoint $endpoint,
        private string $password,
        private Collection $statements
    ) {
    }

    /**
     * @param Collection<string> $statements
     */
    public static function from(
        ServerEndpoint $endpoint,
        string $password,
        Collection $statements
    ): SetupCommand {
        return new SetupCommand(endpoint: $endpoint, password: $password, statements: $statements);
    }

    public function toArguments(): array
    {
        return [
            'env',
            sprintf(self::PASSWORD, $this->password),
            'mysql',
            '-uroot',
            ...$this->endpoint->toArguments(),
            '-e',
            $this->statements->add(self::FLUSH_PRIVILEGES)->joinToString(separator: ' ')
        ];
    }
}
