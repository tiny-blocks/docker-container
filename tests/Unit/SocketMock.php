<?php

declare(strict_types=1);

namespace Test\TinyBlocks\DockerContainer\Unit;

final class SocketMock
{
    private static ?array $connections = null;

    private static array $timeouts = [];

    private static array $addresses = [];

    private static mixed $server = null;

    private function __construct()
    {
    }

    public static function reset(): void
    {
        SocketMock::$server = null;
        SocketMock::$timeouts = [];
        SocketMock::$addresses = [];
        SocketMock::$connections = null;
    }

    public static function answer(string $response): void
    {
        SocketMock::$connections[] = $response;
    }

    public static function refuse(): void
    {
        SocketMock::$connections[] = null;
    }

    public static function connect(string $address, float $timeout): mixed
    {
        SocketMock::$timeouts[] = $timeout;
        SocketMock::$addresses[] = $address;
        $connection = array_shift(SocketMock::$connections);

        if (is_null($connection)) {
            return false;
        }

        [$client, $server] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);

        if ($connection === false) {
            fclose($server);

            return $client;
        }

        fwrite($server, $connection);
        stream_set_blocking($server, false);
        SocketMock::$server = $server;

        return $client;
    }

    public static function holdOpen(): void
    {
        SocketMock::$connections[] = '';
    }

    public static function timeouts(): array
    {
        return SocketMock::$timeouts;
    }

    public static function addresses(): array
    {
        return SocketMock::$addresses;
    }

    public static function requested(): string
    {
        return (string)stream_get_contents(SocketMock::$server);
    }

    public static function closeAtOnce(): void
    {
        SocketMock::$connections[] = false;
    }

    public static function limitReadTo(int $seconds, int $microseconds): void
    {
        SocketMock::$timeouts[] = [$seconds, $microseconds];
    }

    public static function isOverridden(): bool
    {
        return !is_null(SocketMock::$connections);
    }
}
