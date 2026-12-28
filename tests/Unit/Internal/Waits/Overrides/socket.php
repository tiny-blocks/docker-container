<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Waits;

use Test\TinyBlocks\DockerContainer\Unit\SocketMock;

use function stream_set_timeout as limitRead;
use function stream_socket_client as connect;

function stream_socket_client(string $address, ?int &$code, ?string &$reason, float $timeout): mixed
{
    if (SocketMock::isOverridden()) {
        return SocketMock::connect(address: $address, timeout: $timeout);
    }

    return connect($address, $code, $reason, $timeout);
}

function stream_set_timeout(mixed $stream, int $seconds, int $microseconds = 0): bool
{
    if (SocketMock::isOverridden()) {
        SocketMock::limitReadTo(seconds: $seconds, microseconds: $microseconds);
    }

    return limitRead($stream, $seconds, $microseconds);
}
