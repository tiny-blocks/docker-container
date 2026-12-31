<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers\Drivers\MySQL;

use TinyBlocks\DockerContainer\DockerClient;
use TinyBlocks\DockerContainer\ExecutionCompleted;
use TinyBlocks\DockerContainer\Internal\Commands\DockerCommandWithin;
use TinyBlocks\DockerContainer\Internal\Commands\DockerExecute;
use TinyBlocks\DockerContainer\Internal\Containers\Name;
use TinyBlocks\Time\Duration;

final readonly class SchemaCopy
{
    private const string COPY = 'set -e; matches=$1; schema=$2; history=$3; shift 3;'
        . ' [ "$(mysql -uroot -NBe "$matches")" = 1 ];'
        . ' files=$(mktemp -d); trap \'rm -rf "$files"\' EXIT;'
        . ' dump() { mysqldump -uroot --hex-blob --skip-comments --no-tablespaces --set-gtid-purged=OFF "$@"; };'
        . ' dump --events --routines --ignore-table="$schema.$history" "$schema" > "$files/schema";'
        . ' if grep -qF -e "$schema" "$files/schema"; then exit 1; fi;'
        . ' dump "$schema" "$history" > "$files/history";'
        . ' while [ $# -gt 0 ]; do'
        . ' { echo "$1"; cat "$files/schema" "$files/history"; echo "$2"; } | mysql -uroot; shift 2; done';
    private const string PASSWORD = 'MYSQL_PWD=%s';
    private const string CREATE_EMPTY = 'DROP DATABASE IF EXISTS %1$s; CREATE DATABASE %1$s; USE %1$s;';
    private const string NAME_IN_HISTORY = "UPDATE %s SET script = %s WHERE type = 'SCHEMA';";
    private const string COLLATIONS_MATCH = 'SELECT COUNT(*) = 0 FROM information_schema.schemata'
        . ' WHERE default_collation_name <> @@collation_server AND schema_name IN (%s);';

    public function __construct(
        private Name $container,
        private string $schema,
        private string $history,
        private string $rootPassword
    ) {
    }

    public function to(DockerClient $client, Duration $timeout, array $schemas): ExecutionCompleted
    {
        $history = SqlIdentifier::from(value: $this->history)->toString();
        $literals = array_map(
            static fn(string $schema): string => SqlLiteral::from(value: $schema)->toString(),
            [$this->schema, ...$schemas]
        );
        $statements = array_map(static function (string $schema) use ($history): array {
            $identifier = SqlIdentifier::from(value: $schema)->toString();

            return [
                sprintf(self::CREATE_EMPTY, $identifier),
                sprintf(self::NAME_IN_HISTORY, $history, SqlLiteral::from(value: $identifier)->toString())
            ];
        }, $schemas);
        $command = DockerExecute::from(name: $this->container, commands: [
            'env',
            sprintf(self::PASSWORD, $this->rootPassword),
            'sh',
            '-c',
            self::COPY,
            'sh',
            sprintf(self::COLLATIONS_MATCH, implode(', ', $literals)),
            $this->schema,
            $this->history,
            ...array_merge(...$statements)
        ]);

        return $client->executeWithTimeout(command: DockerCommandWithin::from(command: $command, timeout: $timeout));
    }
}
