<?php

declare(strict_types=1);

namespace Test\TinyBlocks\DockerContainer\Models;

final class InspectResponseFixture
{
    private function __construct()
    {
    }

    public static function build(
        string $id = '6acae5967be05d8441b4109eea3e4dec5e775068a2a99d95808afb21b2e0a2c8',
        string $status = 'running',
        string $hostname = 'alpine',
        string $ipAddress = '172.22.0.2',
        bool $autoRemove = false,
        array $environment = [],
        string $networkName = 'bridge',
        array $exposedPorts = [],
        string $healthStatus = '',
        array $hostPortBindings = []
    ): array {
        return [
            'Id'              => $id,
            'Name'            => sprintf('/%s', $hostname),
            'State'           => [
                'Status'  => $status,
                'Health'  => [
                    'Status' => $healthStatus
                ],
                'Running' => $status === 'running'
            ],
            'HostConfig'      => [
                'AutoRemove' => $autoRemove
            ],
            'Config'          => [
                'Hostname'     => $hostname,
                'ExposedPorts' => $exposedPorts,
                'Env'          => $environment
            ],
            'NetworkSettings' => [
                'Ports'    => $hostPortBindings,
                'Networks' => [
                    $networkName => [
                        'IPAddress' => $ipAddress
                    ]
                ]
            ]
        ];
    }

    public static function containerId(): string
    {
        return '6acae5967be05d8441b4109eea3e4dec5e775068a2a99d95808afb21b2e0a2c8';
    }

    public static function shortContainerId(): string
    {
        return '6acae5967be0';
    }
}
