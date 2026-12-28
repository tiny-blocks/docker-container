<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Waits\Conditions;

use TinyBlocks\DockerContainer\InspectableContainer;
use TinyBlocks\DockerContainer\Internal\Waits\PublishedEndpoint;

/**
 * Condition that holds once an HTTP GET to the container is answered with a 2xx status.
 *
 * <p>The request is plain HTTP, starts from the PHP process and follows no redirect. On the host the port must be
 * mapped, or <code>PortNotMapped</code> is raised. Inside Docker the container must join a network the PHP process is
 * on, see <code>withNetwork()</code>.</p>
 */
final readonly class HttpSuccessful implements ContainerCondition
{
    private const string REQUEST_TARGET = '#^(?:/|[a-z][a-z\d+.-]*://)#i';
    private const string SUCCESSFUL_STATUS = '#^HTTP/\S+ 2\d\d\b#';

    private function __construct(private string $path, private int $portOnContainer)
    {
    }

    /**
     * Creates an HttpSuccessful from the path to request and a port of the container.
     *
     * @param string $path The path to request, query included (e.g., "/health"). The leading slash may be left out.
     * @param int $portOnContainer The port inside the container.
     * @return HttpSuccessful The created condition.
     */
    public static function at(string $path, int $portOnContainer): HttpSuccessful
    {
        $template = '/%s';

        return new HttpSuccessful(
            path: preg_match(self::REQUEST_TARGET, $path) === 1 ? $path : sprintf($template, $path),
            portOnContainer: $portOnContainer
        );
    }

    public function isSatisfiedBy(InspectableContainer $container): bool
    {
        $statusLine = PublishedEndpoint::of(container: $container, portOnContainer: $this->portOnContainer)
            ->connect()
            ->statusLineOf(path: $this->path);

        return preg_match(self::SUCCESSFUL_STATUS, $statusLine) === 1;
    }
}
