<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Waits\Conditions;

use TinyBlocks\DockerContainer\InspectableContainer;

/**
 * Condition that holds once the health check declared by the image passes.
 *
 * <p>It never holds for an image that declares no health check.</p>
 */
final readonly class HealthCheckPassing implements ContainerCondition
{
    private function __construct()
    {
    }

    /**
     * Creates a HealthCheckPassing for the health check of the image.
     *
     * @return HealthCheckPassing The created condition.
     */
    public static function ofImage(): HealthCheckPassing
    {
        return new HealthCheckPassing();
    }

    public function isSatisfiedBy(InspectableContainer $container): bool
    {
        return $container->isHealthy();
    }
}
