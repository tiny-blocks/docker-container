<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Waits;

final readonly class EndpointConnection
{
    private const int RESPONSE_TIMEOUT_IN_SECONDS = 5;
    private const int GREETING_TIMEOUT_IN_MICROSECONDS = 100_000;

    public function __construct(private mixed $stream, private string $authority)
    {
    }

    public function isHeldOpen(): bool
    {
        if (!is_resource($this->stream)) {
            return false;
        }

        stream_set_timeout($this->stream, 0, self::GREETING_TIMEOUT_IN_MICROSECONDS);
        @fread($this->stream, 1);

        return !feof($this->stream);
    }

    public function statusLineOf(string $path): string
    {
        if (!is_resource($this->stream)) {
            return '';
        }

        $template = "GET %s HTTP/1.1\r\nHost: %s\r\nConnection: close\r\n\r\n";
        stream_set_timeout($this->stream, self::RESPONSE_TIMEOUT_IN_SECONDS);
        @fwrite($this->stream, sprintf($template, $path, $this->authority));

        return (string)@fgets($this->stream);
    }
}
