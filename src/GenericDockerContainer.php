<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer;

use TinyBlocks\DockerContainer\Exceptions\ContainerExitUnsuccessful;
use TinyBlocks\DockerContainer\Exceptions\ContainerIdEmpty;
use TinyBlocks\DockerContainer\Exceptions\ContainerIdTooShort;
use TinyBlocks\DockerContainer\Exceptions\ContainerNotReusable;
use TinyBlocks\DockerContainer\Exceptions\ContainerStoppedUnexpectedly;
use TinyBlocks\DockerContainer\Exceptions\ContainerWaitTimeout;
use TinyBlocks\DockerContainer\Exceptions\DockerCommandExecutionFailed;
use TinyBlocks\DockerContainer\Exceptions\ImageNameEmpty;
use TinyBlocks\DockerContainer\Internal\Client\CommandLineDockerClient;
use TinyBlocks\DockerContainer\Internal\Client\LogReadingClient;
use TinyBlocks\DockerContainer\Internal\Client\RequestedLogs;
use TinyBlocks\DockerContainer\Internal\Client\TimeBoundClient;
use TinyBlocks\DockerContainer\Internal\Containers\ContainerSharing;
use TinyBlocks\DockerContainer\Internal\Containers\ContainerStartup;
use TinyBlocks\DockerContainer\Internal\Containers\ContainerWaits;
use TinyBlocks\DockerContainer\Internal\Containers\Definitions\ContainerDefinition;
use TinyBlocks\DockerContainer\Internal\Containers\OneShotContainer;
use TinyBlocks\DockerContainer\Waits\Conditions\ContainerCondition;
use TinyBlocks\DockerContainer\Waits\ContainerWaitAfterStarted;
use TinyBlocks\DockerContainer\Waits\ContainerWaitBeforeStarted;
use TinyBlocks\DockerContainer\Waits\ContainerWaitForCondition;
use TinyBlocks\Time\Duration;

/**
 * Immutable definition of a Docker container built from any image, which runs it on demand.
 *
 * <p>Every <code>with*</code> method returns a new definition and leaves the receiver untouched.</p>
 */
final readonly class GenericDockerContainer
{
    private function __construct(
        private ContainerWaits $waits,
        private LogReadingClient $client,
        private ContainerDefinition $definition
    ) {
    }

    /**
     * Creates a GenericDockerContainer from a Docker image.
     *
     * <p>The container gets a unique generated name until withName() replaces it.</p>
     *
     * @param string $image The Docker image name (e.g., "mysql:8.4").
     * @param DockerClient $client The client that executes the Docker commands, the local docker executable by
     *                             default.
     * @return GenericDockerContainer The created container definition.
     * @throws ImageNameEmpty If the image name is empty.
     */
    public static function from(
        string $image,
        DockerClient $client = new CommandLineDockerClient()
    ): GenericDockerContainer {
        return new GenericDockerContainer(
            waits: ContainerWaits::none(),
            client: RequestedLogs::from(client: $client),
            definition: ContainerDefinition::create(image: $image)
        );
    }

    /**
     * Creates and starts the container, then applies the wait strategies registered with withWaitAfterStarted() and
     * waits for the conditions registered with withReadiness().
     *
     * <p>Files registered with copyToContainer() are copied after the container is created and before it
     * starts. A container that fails to receive its files, to start, or to satisfy a wait strategy or a
     * condition is removed.</p>
     *
     * <p>Without a wait strategy or a condition, nothing tells whether the container is still up. Wait for
     * <code>ContainerRunning</code> when it has no better sign of readiness.</p>
     *
     * @param array<int, string> $commands The command, and its arguments, the container runs on startup.
     * @return DisposableContainer&InspectableContainer The started container, owned by this process.
     * @throws ContainerIdEmpty If the client reports an empty container ID.
     * @throws ContainerIdTooShort If the client reports a container ID shorter than 12 characters.
     * @throws ContainerStoppedUnexpectedly If the container stops before it is handed over.
     * @throws DockerCommandExecutionFailed If a Docker command fails.
     * @throws ContainerWaitTimeout If a wait strategy or a condition is not satisfied within its timeout.
     */
    public function run(array $commands = []): DisposableContainer&InspectableContainer
    {
        return new ContainerStartup(waits: $this->waits, client: $this->client, definition: $this->definition)
            ->start(commands: $commands);
    }

    /**
     * Returns a copy of the GenericDockerContainer with the container name replaced.
     *
     * <p>The name identifies the container that runIfNotExists() shares among processes.</p>
     *
     * @param string $name The container name, or an empty string for a unique generated one.
     * @return GenericDockerContainer The copy with the new name.
     */
    public function withName(string $name): GenericDockerContainer
    {
        return clone($this, ['definition' => $this->definition->withName(name: $name)]);
    }

    /**
     * Returns a copy of the GenericDockerContainer with the Docker network replaced.
     *
     * <p>The network is created when the container runs, if it does not exist yet, and labeled
     * <code>tiny-blocks.docker-container=true</code>.</p>
     *
     * @param string $name The name of the Docker network.
     * @return GenericDockerContainer The copy with the new network.
     */
    public function withNetwork(string $name): GenericDockerContainer
    {
        return clone($this, ['definition' => $this->definition->withNetwork(name: $name)]);
    }

    /**
     * Returns a copy of the GenericDockerContainer whose processes run as the user the image declares.
     *
     * <p>By default, the container runs as <code>root</code>, whatever user the image declares. Images that refuse
     * to run as <code>root</code> need this. The files copied or mounted into the container must then be readable
     * by the user of the image.</p>
     *
     * @return GenericDockerContainer The copy that keeps the user of the image.
     */
    public function withImageUser(): GenericDockerContainer
    {
        return clone($this, ['definition' => $this->definition->withImageUser()]);
    }

    /**
     * Returns a copy of the GenericDockerContainer with a condition added that the container must satisfy before it is
     * handed over.
     *
     * <p>The condition is awaited by run() and by runIfNotExists(), for a new and for a reused container, after the
     * wait strategies registered with withWaitAfterStarted(), which a reused container skips. So every process that
     * shares a container receives it ready. The conditions are awaited in the order they were added, each within its
     * own timeout.</p>
     *
     * <p>When a condition is not satisfied, run() removes the container, and runIfNotExists() leaves the shared one
     * as it is.</p>
     *
     * @param Duration $timeout The longest time to wait for the condition, as in {@see ContainerWaitForCondition}.
     * @param ContainerCondition $condition The condition to poll.
     * @return GenericDockerContainer The copy with the added condition.
     */
    public function withReadiness(Duration $timeout, ContainerCondition $condition): GenericDockerContainer
    {
        $wait = ContainerWaitForCondition::untilSatisfied(condition: $condition)->withTimeout(timeout: $timeout);

        return clone($this, ['waits' => $this->waits->withReadiness(wait: $wait)]);
    }

    /**
     * Starts the container unless one with the same name already exists, in which case that one is reused.
     *
     * <p>The returned container is shared by every PHP process that asks for the same name, as in mutation
     * testing, so no single process removes it. When running inside Docker, a reaper container removes it once the
     * current test runner container exits. The wait strategies registered with withWaitAfterStarted() apply only to
     * a newly started container, while the conditions registered with withReadiness() are awaited on a reused one
     * too.</p>
     *
     * <p>Processes asking for the same name at the same time are safe: Docker lets only one of them create the
     * container, and the others reuse it. A container another process has created but not started yet is handed
     * over only once it has started, and a container Docker is about to remove is replaced by a new one. A container
     * kept after it stopped, or paused, is never handed over nor removed.</p>
     *
     * @param array<int, string> $commands The command, and its arguments, a new container runs on startup.
     * @return InspectableContainer&SharedContainer The existing or newly started container.
     * @throws ContainerIdEmpty If the client reports an empty container ID.
     * @throws ContainerIdTooShort If the client reports a container ID shorter than 12 characters.
     * @throws ContainerNotReusable If a container with the same name exists but is stopped or paused.
     * @throws ContainerStoppedUnexpectedly If the container stops before it is handed over.
     * @throws DockerCommandExecutionFailed If a Docker command fails.
     * @throws ContainerWaitTimeout If a wait strategy or a condition is not satisfied within its timeout.
     */
    public function runIfNotExists(array $commands = []): InspectableContainer&SharedContainer
    {
        $startup = new ContainerStartup(waits: $this->waits, client: $this->client, definition: $this->definition);

        return new ContainerSharing(client: $this->client, startup: $startup, definition: $this->definition)
            ->share(commands: $commands);
    }

    /**
     * Returns a copy of the GenericDockerContainer with a tmpfs mount added inside the container.
     *
     * <p>The mounted directory lives in memory, starts empty, and its content is discarded when the container
     * stops. Files that copyToContainer() puts there are not seen.</p>
     *
     * @param string $pathOnContainer The directory inside the container backed by memory.
     * @return GenericDockerContainer The copy with the added tmpfs mount.
     */
    public function withTmpfsMount(string $pathOnContainer): GenericDockerContainer
    {
        return clone($this, ['definition' => $this->definition->withTmpfsMount(pathOnContainer: $pathOnContainer)]);
    }

    /**
     * Returns a copy of the GenericDockerContainer with a file or directory added to copy into the container.
     *
     * <p>The copy happens after the container is created and before it starts, so its command already sees
     * the files.</p>
     *
     * @param string $pathOnHost The absolute path on the host.
     * @param string $pathOnContainer The target path inside the container.
     * @return GenericDockerContainer The copy with the added file or directory.
     */
    public function copyToContainer(string $pathOnHost, string $pathOnContainer): GenericDockerContainer
    {
        return clone($this, [
            'definition' => $this->definition->withCopyInstruction(
                pathOnHost: $pathOnHost,
                pathOnContainer: $pathOnContainer
            )
        ]);
    }

    /**
     * Runs the container until it exits and returns what it wrote.
     *
     * <p>The container is created, receives the files registered with copyToContainer(), then starts attached.
     * It is removed once it exits, successfully or not, or once the timeout elapses.</p>
     *
     * @param Duration $timeout The longest time the container may run.
     * @param array<int, string> $commands The command, and its arguments, the container runs.
     * @return ExecutionCompleted The successful outcome, carrying the standard output of the container.
     * @throws ContainerIdEmpty If the client reports an empty container ID.
     * @throws ContainerIdTooShort If the client reports a container ID shorter than 12 characters.
     * @throws DockerCommandExecutionFailed If the container cannot be created, receive its files, or join its network
     *                                      because the network cannot be created.
     * @throws ContainerWaitTimeout If a wait strategy before the run is not satisfied, or if the container does
     *                              not exit within the timeout.
     * @throws ContainerExitUnsuccessful If the container exits with a non-zero status, carrying its error output.
     */
    public function runToCompletion(Duration $timeout, array $commands = []): ExecutionCompleted
    {
        $this->waits->waitBeforeRun();

        $oneShot = new OneShotContainer(client: $this->client);

        return $oneShot->run(timeout: $timeout, commands: $commands, definition: $this->definition);
    }

    /**
     * Returns a copy of the GenericDockerContainer with a port mapping added between the host and the container.
     *
     * @param int $portOnHost The port on the host machine, or 0 for a port Docker picks.
     * @param int $portOnContainer The port inside the container.
     * @return GenericDockerContainer The copy with the added port mapping.
     */
    public function withPortMapping(int $portOnHost, int $portOnContainer): GenericDockerContainer
    {
        return clone($this, [
            'definition' => $this->definition->withPortMapping(
                portOnHost: $portOnHost,
                portOnContainer: $portOnContainer
            )
        ]);
    }

    /**
     * Returns a copy of the GenericDockerContainer with the image pull timeout replaced.
     *
     * <p>The timeout bounds how long creating the container may take, which includes pulling the image when it
     * is not available locally. It defaults to 300 seconds.</p>
     *
     * @param Duration $timeout The longest time creating the container, image pull included, may take.
     * @return GenericDockerContainer The copy with the new image pull timeout.
     */
    public function withPullTimeout(Duration $timeout): GenericDockerContainer
    {
        return clone($this, ['definition' => $this->definition->withPullTimeout(timeout: $timeout)]);
    }

    /**
     * Returns a copy of the GenericDockerContainer with an option of <code>docker create</code> added.
     *
     * <p>It is for an option without a method of its own, such as <code>platform</code>, <code>label</code> or
     * <code>shm-size</code>. An option that takes no value, such as <code>init</code>, receives <code>true</code>. For
     * the name, the networks, the ports, the volumes, the environment variables and the automatic removal, the methods
     * of this class are the way.</p>
     *
     * @param string $name The long name of the option, without the dashes (e.g., "platform").
     * @param string $value The value of the option (e.g., "linux/amd64").
     * @return GenericDockerContainer The copy with the added option.
     */
    public function withCreateOption(string $name, string $value): GenericDockerContainer
    {
        return clone($this, ['definition' => $this->definition->withCreateOption(name: $name, value: $value)]);
    }

    /**
     * Returns a copy of the GenericDockerContainer with a volume mapping added between the host and the container.
     *
     * @param string $pathOnHost The absolute path on the host.
     * @param string $pathOnContainer The target path inside the container.
     * @return GenericDockerContainer The copy with the added volume mapping.
     */
    public function withVolumeMapping(string $pathOnHost, string $pathOnContainer): GenericDockerContainer
    {
        return clone($this, [
            'definition' => $this->definition->withVolumeMapping(
                pathOnHost: $pathOnHost,
                pathOnContainer: $pathOnContainer
            )
        ]);
    }

    /**
     * Returns a copy of the GenericDockerContainer with a wait strategy added, applied before the container runs.
     *
     * <p>The wait strategies apply in the order they were added.</p>
     *
     * @param ContainerWaitBeforeStarted $wait The wait strategy applied before the container runs.
     * @return GenericDockerContainer The copy with the added wait strategy.
     */
    public function withWaitBeforeRun(ContainerWaitBeforeStarted $wait): GenericDockerContainer
    {
        return clone($this, ['waits' => $this->waits->withBeforeRun(wait: $wait)]);
    }

    /**
     * Returns a copy of the GenericDockerContainer that Docker keeps after it stops.
     *
     * <p>By default, Docker removes the container once it stops.</p>
     *
     * @return GenericDockerContainer The copy without automatic removal.
     */
    public function withoutAutoRemove(): GenericDockerContainer
    {
        return clone($this, ['definition' => $this->definition->withoutAutoRemove()]);
    }

    /**
     * Returns a copy of the GenericDockerContainer with the timeout of its plain Docker commands replaced.
     *
     * <p>The timeout bounds each file copied into the container, each command run inside it with
     * <code>executeAfterStarted()</code>, and every other Docker command that has no timeout of its own. Until it is
     * set, the default timeout of the client applies, 60 seconds for the local docker executable. A command that
     * reaches the timeout is given up, not ended, and may go on inside the container.</p>
     *
     * @param Duration $timeout The longest time each command may take.
     * @return GenericDockerContainer The copy with the new command timeout.
     */
    public function withCommandTimeout(Duration $timeout): GenericDockerContainer
    {
        return clone($this, ['client' => new TimeBoundClient(client: $this->client, timeout: $timeout)]);
    }

    /**
     * Returns a copy of the GenericDockerContainer with a wait strategy added, applied after run() starts the
     * container.
     *
     * <p>The wait strategies apply in the order they were added.</p>
     *
     * @param ContainerWaitAfterStarted $wait The wait strategy applied after the container starts.
     * @return GenericDockerContainer The copy with the added wait strategy.
     */
    public function withWaitAfterStarted(ContainerWaitAfterStarted $wait): GenericDockerContainer
    {
        return clone($this, ['waits' => $this->waits->withAfterStarted(wait: $wait)]);
    }

    /**
     * Returns a copy of the GenericDockerContainer with an environment variable added.
     *
     * @param string $key The environment variable name.
     * @param string $value The environment variable value.
     * @return GenericDockerContainer The copy with the added environment variable.
     */
    public function withEnvironmentVariable(string $key, string $value): GenericDockerContainer
    {
        return clone($this, ['definition' => $this->definition->withEnvironmentVariable(key: $key, value: $value)]);
    }
}
