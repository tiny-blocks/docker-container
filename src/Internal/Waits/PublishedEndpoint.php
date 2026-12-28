<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Waits;

use TinyBlocks\DockerContainer\Exceptions\PortNotMapped;
use TinyBlocks\DockerContainer\InspectableContainer;

final readonly class PublishedEndpoint
{
    private const int HTTP_PORT = 80;
    private const float CONNECTION_TIMEOUT_IN_SECONDS = 1.0;

    private function __construct(private string $host, private int $port)
    {
    }

    public static function of(InspectableContainer $container, int $portOnContainer): PublishedEndpoint
    {
        $port = $container->getMappedPorts()->connectionPortOf(portOnContainer: $portOnContainer);

        if (is_null($port)) {
            throw new PortNotMapped(name: $container->getName(), portOnContainer: $portOnContainer);
        }

        return new PublishedEndpoint(host: $container->getAddress()->getHostForConnection(), port: $port);
    }

    public function connect(): EndpointConnection
    {
        $template = '%s:%d';
        $endpoint = sprintf($template, $this->host, $this->port);
        $addressTemplate = 'tcp://%s';
        $address = sprintf($addressTemplate, $endpoint);

        return new EndpointConnection(
            stream: @stream_socket_client($address, $code, $reason, self::CONNECTION_TIMEOUT_IN_SECONDS),
            authority: $this->port === self::HTTP_PORT ? $this->host : $endpoint
        );
    }
}
