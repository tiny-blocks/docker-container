<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers\Drivers\MySQL;

enum ServerEndpoint: string
{
    case SOCKET = 'socket';
    case NETWORK = 'network';

    public function toArguments(): array
    {
        return match ($this) {
            self::SOCKET  => [],
            self::NETWORK => ['-h', '127.0.0.1']
        };
    }
}
