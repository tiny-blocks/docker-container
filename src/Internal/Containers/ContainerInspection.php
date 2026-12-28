<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers;

use TinyBlocks\DockerContainer\Internal\Containers\Address\Address;
use TinyBlocks\DockerContainer\Internal\Containers\Address\Hostname;
use TinyBlocks\DockerContainer\Internal\Containers\Address\IP;
use TinyBlocks\DockerContainer\Internal\Containers\Address\Ports;
use TinyBlocks\DockerContainer\Internal\Containers\Environment\EnvironmentVariables;

final readonly class ContainerInspection
{
    private const int LIMIT = 2;
    private const string HEALTHY = 'healthy';
    private const string SEPARATOR = '=';

    private function __construct(private array $inspectResult)
    {
    }

    public static function tryFrom(string $output): ?ContainerInspection
    {
        $inspectPayload = json_decode($output, true);

        if (!is_array($inspectPayload) || empty($inspectPayload[0]) || !is_array($inspectPayload[0])) {
            return null;
        }

        return new ContainerInspection(inspectResult: $inspectPayload[0]);
    }

    public function status(): ContainerStatus
    {
        return ContainerStatus::fromState(state: ($this->inspectResult['State']['Status'] ?? ''));
    }

    public function belongsTo(Name $name): bool
    {
        $reported = (string)($this->inspectResult['Name'] ?? '');

        return $reported === '' || $name->matches(reported: $reported);
    }

    public function isHealthy(): bool
    {
        return ($this->inspectResult['State']['Health']['Status'] ?? '') === self::HEALTHY;
    }

    public function toAddress(): Address
    {
        $configuration = ($this->inspectResult['Config'] ?? []);
        $networkSettings = ($this->inspectResult['NetworkSettings'] ?? []);
        $network = array_first(($networkSettings['Networks'] ?? []));

        return Address::from(
            ip: IP::from(value: ($network['IPAddress'] ?? '')),
            ports: Ports::from(
                exposedPorts: ($configuration['ExposedPorts'] ?? []),
                portBindings: ($networkSettings['Ports'] ?? [])
            ),
            hostname: Hostname::from(value: ($configuration['Hostname'] ?? ''))
        );
    }

    public function isSettling(): bool
    {
        $status = $this->status();
        $isRemovedOnceStopped = ($this->inspectResult['HostConfig']['AutoRemove'] ?? null) === true;

        return $status->isTransient() || ($isRemovedOnceStopped && $status->hasStopped());
    }

    public function toContainerId(): ContainerId
    {
        return ContainerId::from(value: (string)($this->inspectResult['Id'] ?? ''));
    }

    public function toEnvironmentVariables(): EnvironmentVariables
    {
        $rawEnvironment = ($this->inspectResult['Config']['Env'] ?? []);
        $variables = [];

        foreach ($rawEnvironment as $variable) {
            [$key, $value] = array_pad(explode(self::SEPARATOR, $variable, self::LIMIT), self::LIMIT, '');
            $variables[$key] = $value;
        }

        return EnvironmentVariables::from(variables: $variables);
    }
}
