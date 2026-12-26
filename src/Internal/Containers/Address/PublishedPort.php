<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers\Address;

final readonly class PublishedPort
{
    private const string IPV6_MARK = ':';

    private function __construct(private string $hostIp, public int $portOnHost, private string $portOnContainer)
    {
    }

    public static function from(array $binding, string $portOnContainer): PublishedPort
    {
        return new PublishedPort(
            hostIp: ($binding['HostIp'] ?? ''),
            portOnHost: (int)($binding['HostPort'] ?? 0),
            portOnContainer: $portOnContainer
        );
    }

    public function maps(int $portOnContainer): bool
    {
        $template = '%d/tcp';

        return $this->portOnContainer === sprintf($template, $portOnContainer);
    }

    public function isIpv4(): bool
    {
        return !str_contains($this->hostIp, self::IPV6_MARK);
    }

    public function isAssigned(): bool
    {
        return $this->portOnHost !== 0;
    }
}
