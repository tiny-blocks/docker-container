<?php

declare(strict_types=1);

namespace Test\TinyBlocks\DockerContainer\Unit;

use Throwable;
use TinyBlocks\DockerContainer\DockerClient;
use TinyBlocks\DockerContainer\DockerCommand;
use TinyBlocks\DockerContainer\DockerCommandWithTimeout;
use TinyBlocks\DockerContainer\ExecutionCompleted;

final class ClientMock implements DockerClient
{
    private const array UNANSWERED = [
        'docker cp'                       => ['', true],
        'docker ps'                       => ['', false],
        'docker rm'                       => ['', true],
        'docker run'                      => ['', true],
        'docker exec'                     => ['', true],
        'docker logs'                     => ['', true],
        'docker stop'                     => ['', true],
        'docker start'                    => ['', true],
        'docker create'                   => ['', true],
        'docker inspect'                  => ['[null]', false],
        'docker network prune'            => ['', true],
        'docker network create'           => ['', true],
        'docker start --attach'           => ['', true],
        'docker inspect --type container' => ['', false],
        ''                                => ['', true]
    ];

    private array $responses = [
        'docker inspect --type container' => [],
        'docker network create'           => [],
        'docker network prune'            => [],
        'docker start --attach'           => [],
        'docker inspect'                  => [],
        'docker create'                   => [],
        'docker start'                    => [],
        'docker stop'                     => [],
        'docker exec'                     => [],
        'docker logs'                     => [],
        'docker run'                      => [],
        'docker cp'                       => [],
        'docker ps'                       => [],
        'docker rm'                       => [],
        ''                                => []
    ];

    private array $executedArguments = [];

    private array $requestedTimeouts = [];

    public function execute(DockerCommand $command): ExecutionCompleted
    {
        $arguments = $command->toArguments();
        $commandLine = implode(' ', $arguments);
        $this->executedArguments[] = $arguments;

        $prefix = (string)array_find(
            array_keys($this->responses),
            static fn(string $prefix): bool => str_starts_with($commandLine, $prefix)
        );
        $response = (array_shift($this->responses[$prefix]) ?? self::UNANSWERED[$prefix]);

        if ($response instanceof Throwable) {
            throw $response;
        }

        [$output, $isSuccessful] = $response;

        return new ExecutionCompletedMock(output: (string)$output, successful: $isSuccessful);
    }

    public function executeWithTimeout(DockerCommandWithTimeout $command): ExecutionCompleted
    {
        $this->requestedTimeouts[] = $command->timeout()->toSeconds();

        return $this->execute(command: $command);
    }

    public function getExecutedArguments(): array
    {
        return $this->executedArguments;
    }

    public function getRequestedTimeouts(): array
    {
        return $this->requestedTimeouts;
    }

    public function withDockerCopyResponse(string $output, bool $isSuccessful = true): void
    {
        $this->responses['docker cp'][] = [$output, $isSuccessful];
    }

    public function withDockerListResponse(string $output): void
    {
        $this->responses['docker ps'][] = [$output, !empty($output)];
    }

    public function withDockerLogsResponse(string $output, bool $isSuccessful = true): void
    {
        $this->responses['docker logs'][] = [$output, $isSuccessful];
    }

    public function withDockerStopResponse(string $output, bool $isSuccessful = true): void
    {
        $this->responses['docker stop'][] = [$output, $isSuccessful];
    }

    public function getExecutedCommandLines(): array
    {
        return array_map(static fn(array $arguments): string => implode(' ', $arguments), $this->executedArguments);
    }

    public function withDockerListException(Throwable $exception): void
    {
        $this->responses['docker ps'][] = $exception;
    }

    public function withDockerStartResponse(string $output, bool $isSuccessful = true): void
    {
        $this->responses['docker start'][] = [$output, $isSuccessful];
    }

    public function withDockerCreateResponse(string $output, bool $isSuccessful = true): void
    {
        $this->responses['docker create'][] = [$output, $isSuccessful];
    }

    public function withDockerLookupResponse(array $inspectResult): void
    {
        $this->responses['docker inspect --type container'][] = [json_encode([$inspectResult]), true];
    }

    public function withDockerRemoveResponse(string $output, bool $isSuccessful = true): void
    {
        $this->responses['docker rm'][] = [$output, $isSuccessful];
    }

    public function withDockerStartException(Throwable $exception): void
    {
        $this->responses['docker start'][] = $exception;
    }

    public function withDockerExecuteResponse(string $output, bool $isSuccessful = true): void
    {
        $this->responses['docker exec'][] = [$output, $isSuccessful];
    }

    public function withDockerInspectResponse(array $inspectResult): void
    {
        $this->responses['docker inspect'][] = [json_encode([$inspectResult]), !empty($inspectResult)];
    }

    public function withDockerReaperException(Throwable $exception): void
    {
        $this->responses['docker run'][] = $exception;
    }

    public function withDockerRemoveException(Throwable $exception): void
    {
        $this->responses['docker rm'][] = $exception;
    }

    public function withDockerExecuteException(Throwable $exception): void
    {
        $this->responses['docker exec'][] = $exception;
    }

    public function withFailedDockerListResponse(string $output): void
    {
        $this->responses['docker ps'][] = [$output, false];
    }

    public function withDockerAttachedStartResponse(string $output, bool $isSuccessful = true): void
    {
        $this->responses['docker start --attach'][] = [$output, $isSuccessful];
    }

    public function withDockerNetworkCreateResponse(string $output, bool $isSuccessful = true): void
    {
        $this->responses['docker network create'][] = [$output, $isSuccessful];
    }

    public function withDockerNetworkPruneException(Throwable $exception): void
    {
        $this->responses['docker network prune'][] = $exception;
    }

    public function withFailedDockerInspectResponse(string $output): void
    {
        $this->responses['docker inspect'][] = [$output, false];
    }

    public function withMissingDockerLookupResponse(): void
    {
        $this->responses['docker inspect --type container'][] = ['', false];
    }

    public function withDockerAttachedStartException(Throwable $exception): void
    {
        $this->responses['docker start --attach'][] = $exception;
    }

    public function withRefusedDockerCreateResponses(int $times, string $output): void
    {
        array_push($this->responses['docker create'], ...array_fill(0, $times, [$output, false]));
    }
}
