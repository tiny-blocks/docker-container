<?php

declare(strict_types=1);

namespace Test\TinyBlocks\DockerContainer\Unit\Waits;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Test\TinyBlocks\DockerContainer\Models\InspectResponseFixture;
use Test\TinyBlocks\DockerContainer\Unit\ClientMock;
use Test\TinyBlocks\DockerContainer\Unit\ClockMock;
use Test\TinyBlocks\DockerContainer\Unit\DockerExecutable;
use Test\TinyBlocks\DockerContainer\Unit\HostMock;
use Test\TinyBlocks\DockerContainer\Unit\SocketMock;
use TinyBlocks\DockerContainer\ContainerStarted;
use TinyBlocks\DockerContainer\Exceptions\ContainerNotInspectable;
use TinyBlocks\DockerContainer\Exceptions\ContainerStoppedUnexpectedly;
use TinyBlocks\DockerContainer\Exceptions\ContainerWaitTimeout;
use TinyBlocks\DockerContainer\Exceptions\LogPatternInvalid;
use TinyBlocks\DockerContainer\Exceptions\PortNotMapped;
use TinyBlocks\DockerContainer\GenericDockerContainer;
use TinyBlocks\DockerContainer\InspectableContainer;
use TinyBlocks\DockerContainer\Waits\Conditions\CommandSuccessful;
use TinyBlocks\DockerContainer\Waits\Conditions\ContainerCondition;
use TinyBlocks\DockerContainer\Waits\Conditions\ContainerReady;
use TinyBlocks\DockerContainer\Waits\Conditions\ContainerRunning;
use TinyBlocks\DockerContainer\Waits\Conditions\HealthCheckPassing;
use TinyBlocks\DockerContainer\Waits\Conditions\HttpSuccessful;
use TinyBlocks\DockerContainer\Waits\Conditions\LogMessageWritten;
use TinyBlocks\DockerContainer\Waits\Conditions\PortListening;
use TinyBlocks\DockerContainer\Waits\ContainerWaitForCondition;
use TinyBlocks\DockerContainer\Waits\ContainerWaitForDependency;
use TinyBlocks\Time\Duration;

final class ContainerWaitForConditionTest extends TestCase
{
    private ClientMock $client;

    private GenericDockerContainer $container;

    protected function setUp(): void
    {
        ClockMock::freeze();
        HostMock::outsideDocker();

        $this->client = new ClientMock();
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'awaited',
                hostPortBindings: ['80/tcp' => [['HostIp' => '0.0.0.0', 'HostPort' => '49153']]]
            )
        );
        $this->container = GenericDockerContainer::from(image: 'alpine:latest', client: $this->client)
            ->withName(name: 'awaited');
    }

    protected function tearDown(): void
    {
        HostMock::reset();
        ClockMock::release();
        SocketMock::reset();
        DockerExecutable::restore();
    }

    public function testWaitWhenPortIsNotMappedThenPortNotMapped(): void
    {
        /** @Given a wait for a port the container does not map */
        $wait = ContainerWaitForCondition::untilSatisfied(condition: PortListening::on(portOnContainer: 6379));

        /** @Then an exception naming the port and the container should be thrown */
        $this->expectException(PortNotMapped::class);
        $this->expectExceptionMessage(
            'Port <6379> of container <awaited> is not mapped to the host. Map it with withPortMapping().'
        );

        /** @When the container is started */
        $this->container->withWaitAfterStarted(wait: $wait)->run();
    }

    public function testWaitWhenContainerKeepsRunningThenItIsReady(): void
    {
        /** @Given a container that is not running at the first reading */
        $this->client->withDockerInspectResponse(inspectResult: InspectResponseFixture::build(status: 'created'));

        /** @And that is alive after it */
        $this->client->withDockerInspectResponse(inspectResult: InspectResponseFixture::build(status: 'created'));

        /** @And that is then running in two readings */
        $this->client->withDockerInspectResponse(inspectResult: InspectResponseFixture::build());
        $this->client->withDockerInspectResponse(inspectResult: InspectResponseFixture::build());

        /** @When it is started and awaited until it runs */
        $this->container
            ->withWaitAfterStarted(
                wait: ContainerWaitForCondition::untilSatisfied(condition: ContainerRunning::create())
            )
            ->run();

        /** @Then it should be handed over after the two readings in a row */
        self::assertSame(0.5, ClockMock::elapsedInSeconds());
    }

    public function testWaitWhenLogsCannotBeReadThenTheyAreReadAgain(): void
    {
        /** @Given a wait for a message */
        $wait = ContainerWaitForCondition::untilSatisfied(
            condition: LogMessageWritten::containing(message: 'denied')
        );

        /** @And the logs cannot be read at first, with an error that carries the same text */
        $this->client->withDockerLogsResponse(output: 'permission denied', isSuccessful: false);

        /** @And they carry the message afterward */
        $this->client->withDockerLogsResponse(output: 'access denied');

        /** @When the container is started */
        $this->container->withWaitAfterStarted(wait: $wait)->run();

        /** @Then the error should not have been taken for the logs */
        self::assertSame(0.25, ClockMock::elapsedInSeconds());
    }

    public function testWaitWhenCommandSucceedsThenTheContainerIsReady(): void
    {
        /** @Given a wait for a command to succeed inside the container */
        $wait = ContainerWaitForCondition::untilSatisfied(
            condition: CommandSuccessful::running(commands: ['redis-cli', 'ping'])
        );

        /** @And the command fails once before it succeeds */
        $this->client->withDockerExecuteResponse(output: 'refused', isSuccessful: false);
        $this->client->withDockerExecuteResponse(output: 'PONG');

        /** @When the container is started */
        $this->container->withWaitAfterStarted(wait: $wait)->run();

        /** @Then the command should have run until it succeeded */
        self::assertSame(0.25, ClockMock::elapsedInSeconds());
        self::assertSame('docker exec awaited redis-cli ping', array_last($this->client->getExecutedCommandLines()));
    }

    public function testWaitWhenTimeoutIsGivenThenItReplacesTheDefault(): void
    {
        /** @Given a wait for a message the logs never carry, bounded by two seconds */
        $wait = ContainerWaitForCondition::untilSatisfied(condition: LogMessageWritten::containing(message: 'ready'))
            ->withTimeout(timeout: Duration::fromSeconds(seconds: 2));

        /** @Then a timeout exception carrying two seconds should be thrown */
        $this->expectException(ContainerWaitTimeout::class);
        $this->expectExceptionMessage('Container readiness check timed out after <2> seconds.');

        /** @When the container is started */
        $this->container->withWaitAfterStarted(wait: $wait)->run();
    }

    public function testWaitWhenServerSpeaksFirstThenThePortIsListening(): void
    {
        /** @Given a wait for a port of the container */
        $wait = ContainerWaitForCondition::untilSatisfied(condition: PortListening::on(portOnContainer: 80));

        /** @And the server greets whoever connects */
        SocketMock::answer(response: '220 ready');

        /** @When the container is started */
        $this->container->withWaitAfterStarted(wait: $wait)->run();

        /** @Then the first connection should end the wait */
        self::assertSame(0.0, ClockMock::elapsedInSeconds());
    }

    public function testWaitWhenACommandHangsThenItIsGivenUpAtTheTimeout(): void
    {
        /** @Given a docker executable whose commands inside the container hang */
        DockerExecutable::replaceWith(script: sprintf(
            <<<'SHELL'
                case "$1" in
                    create)  echo '%s' ;;
                    inspect) echo '%s' ;;
                    logs)    echo booting ;;
                    exec)    exec sleep 10 ;;
                esac
                SHELL,
            InspectResponseFixture::containerId(),
            json_encode([InspectResponseFixture::build(hostname: 'awaited')])
        ));

        /** @And the clock of the machine */
        ClockMock::release();

        /** @And the moment the wait begins */
        $begin = hrtime(true);

        try {
            /** @When the container is started and a command is awaited for one second */
            GenericDockerContainer::from(image: 'alpine:latest')
                ->withName(name: 'awaited')
                ->withReadiness(
                    timeout: Duration::fromSeconds(seconds: 1),
                    condition: CommandSuccessful::running(commands: ['ping'])
                )
                ->run();
        } catch (ContainerWaitTimeout $failure) {
            /** @Then the failure should be the timeout, long before the command would end */
            self::assertStringStartsWith(
                'Container readiness check timed out after <1> seconds.',
                $failure->getMessage()
            );
            self::assertLessThan(5_000_000_000, (hrtime(true) - $begin));
        }
    }

    public function testWaitWhenHealthCheckPassesThenTheContainerIsReady(): void
    {
        /** @Given a wait for the health check of the image */
        $wait = ContainerWaitForCondition::untilSatisfied(condition: HealthCheckPassing::ofImage());

        /** @And the health check is still starting */
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(healthStatus: 'starting')
        );

        /** @And the container is alive */
        $this->client->withDockerInspectResponse(inspectResult: InspectResponseFixture::build());

        /** @And the health check then passes */
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(healthStatus: 'healthy')
        );

        /** @When the container is started */
        $this->container->withWaitAfterStarted(wait: $wait)->run();

        /** @Then the wait should end once the health check passes */
        self::assertSame(0.25, ClockMock::elapsedInSeconds());
    }

    #[DataProvider('stoppedStatusesDataProvider')]
    public function testWaitWhenContainerStopsThenItFailsAtOnceWithTheLogs(string $status): void
    {
        /** @Given a wait for a command that never succeeds */
        $wait = ContainerWaitForCondition::untilSatisfied(condition: CommandSuccessful::running(commands: ['true']));

        /** @And the command fails */
        $this->client->withDockerExecuteResponse(output: 'not running', isSuccessful: false);

        /** @And the container has stopped */
        $this->client->withDockerInspectResponse(inspectResult: InspectResponseFixture::build(status: $status));

        /** @And its logs tell why */
        $this->client->withDockerLogsResponse(output: "booting\nmissing setting\n");

        try {
            /** @When the container is started */
            $this->container->withWaitAfterStarted(wait: $wait)->run();
        } catch (ContainerStoppedUnexpectedly $failure) {
            /** @Then the failure should carry the last log lines, before any time is spent and any log is lost */
            self::assertSame(
                "Container <awaited> stopped before it was ready. Last log lines: <booting\nmissing setting>.",
                $failure->getMessage()
            );
            self::assertSame(0.0, ClockMock::elapsedInSeconds());
            self::assertSame(
                ['docker inspect 6acae5967be0', 'docker logs 6acae5967be0', 'docker rm --force --volumes 6acae5967be0'],
                array_slice($this->client->getExecutedCommandLines(), -3)
            );
        }
    }

    #[DataProvider('requestedPathsDataProvider')]
    public function testWaitWhenHttpIsRequestedThenTheRequestTargetIsValid(string $path, string $target): void
    {
        /** @Given the code runs inside Docker, where the port of the container is used */
        HostMock::insideDocker();

        /** @And a wait for a successful HTTP answer to the given path */
        $wait = ContainerWaitForCondition::untilSatisfied(
            condition: HttpSuccessful::at(path: $path, portOnContainer: 80)
        );

        /** @And the server answers with success */
        SocketMock::answer(response: "HTTP/1.1 200 OK\r\n\r\n");

        /** @When the container is started */
        $this->container->withWaitAfterStarted(wait: $wait)->run();

        /** @Then the target should be valid, and the host should leave the default port of HTTP out */
        self::assertSame(
            sprintf("GET %s HTTP/1.1\r\nHost: awaited\r\nConnection: close\r\n\r\n", $target),
            SocketMock::requested()
        );
    }

    public function testWaitWhenLogsCarryTheMessageThenTheContainerIsReady(): void
    {
        /** @Given a wait for a message whose characters are special in a regular expression */
        $wait = ContainerWaitForCondition::untilSatisfied(
            condition: LogMessageWritten::containing(message: 'ready (1/1)')
        );

        /** @And the logs carry the message only on the second read */
        $this->client->withDockerLogsResponse(output: 'starting');
        $this->client->withDockerLogsResponse(output: "starting\nready (1/1)\n");

        /** @When the container is started */
        $this->container->withWaitAfterStarted(wait: $wait)->run();

        /** @Then the wait should end a quarter of a second after the first check */
        self::assertSame(0.25, ClockMock::elapsedInSeconds());
        self::assertSame('docker logs 6acae5967be0', array_last($this->client->getExecutedCommandLines()));
    }

    public function testWaitWhenLogsMatchThePatternThenTheContainerIsReady(): void
    {
        /** @Given a wait for a message that must be written twice */
        $wait = ContainerWaitForCondition::untilSatisfied(
            condition: LogMessageWritten::matching(pattern: '/(ready.*){2}/s')
        );

        /** @And the logs carry the message once, then twice */
        $this->client->withDockerLogsResponse(output: "ready\n");
        $this->client->withDockerLogsResponse(output: "ready\nready\n");

        /** @When the container is started */
        $this->container->withWaitAfterStarted(wait: $wait)->run();

        /** @Then the wait should end once the message is written twice */
        self::assertSame(0.25, ClockMock::elapsedInSeconds());
    }

    public function testWaitWhenInsideDockerThenThePortOfTheContainerIsUsed(): void
    {
        /** @Given the code runs inside Docker */
        HostMock::insideDocker();

        /** @And a wait for a port the container does not map */
        $wait = ContainerWaitForCondition::untilSatisfied(condition: PortListening::on(portOnContainer: 6379));

        /** @And the connection is held open */
        SocketMock::holdOpen();

        /** @When the container is started */
        $this->container->withWaitAfterStarted(wait: $wait)->run();

        /** @Then the connection should target the hostname and the port of the container */
        self::assertSame(['tcp://awaited:6379'], SocketMock::addresses());
    }

    public function testWaitWhenPortHoldsAConnectionThenTheContainerIsReady(): void
    {
        /** @Given a wait for a port of the container */
        $wait = ContainerWaitForCondition::untilSatisfied(condition: PortListening::on(portOnContainer: 80));

        /** @And the port refuses the first connection */
        SocketMock::refuse();

        /** @And Docker accepts the second one and closes it, since nothing listens inside the container */
        SocketMock::closeAtOnce();

        /** @And the third connection is held open */
        SocketMock::holdOpen();

        /** @When the container is started */
        $this->container->withWaitAfterStarted(wait: $wait)->run();

        /** @Then only the connection held open should end the wait */
        self::assertSame(0.5, ClockMock::elapsedInSeconds());
        self::assertSame(array_fill(0, 3, 'tcp://127.0.0.1:49153'), SocketMock::addresses());
        self::assertSame([1.0, 1.0, [0, 100_000], 1.0, [0, 100_000]], SocketMock::timeouts());
    }

    public function testWaitWhenCheckRunsCommandsThenEachReceivesTheTimeLeft(): void
    {
        /** @Given a wait of two seconds for a command to succeed */
        $wait = ContainerWaitForCondition::untilSatisfied(condition: CommandSuccessful::running(commands: ['true']))
            ->withTimeout(timeout: Duration::fromSeconds(seconds: 2));

        /** @And the command fails four times before it succeeds */
        array_map(
            fn(string $output) => $this->client->withDockerExecuteResponse(output: $output, isSuccessful: false),
            array_fill(0, 4, 'refused')
        );

        /** @When the container is started */
        $this->container->withWaitAfterStarted(wait: $wait)->run();

        /** @Then each check should receive the time that is left, in whole seconds rounded up */
        self::assertSame([2, 2, 2, 2, 1], array_slice($this->client->getRequestedTimeouts(), 1));
    }

    public function testWaitWhenTimeoutElapsesThenTheLogsAreNoLongerFollowed(): void
    {
        /** @Given a Docker client that follows the logs of a container that keeps running */
        DockerExecutable::replaceWith(script: sprintf(
            <<<'SHELL'
                case "$1" in
                    create)  echo '%s' ;;
                    inspect) echo '%s' ;;
                    logs)    [ "$2" = --follow ] && echo $$ > "$0.follower" && exec sleep 5 ;;
                    exec)    exit 1 ;;
                esac
                SHELL,
            InspectResponseFixture::containerId(),
            json_encode([InspectResponseFixture::build()])
        ));

        /** @And a wait for a command that never succeeds */
        $wait = ContainerWaitForCondition::untilSatisfied(condition: CommandSuccessful::running(commands: ['true']));

        try {
            /** @When the container is started */
            GenericDockerContainer::from(image: 'alpine:latest')->withWaitAfterStarted(wait: $wait)->run();
        } catch (ContainerWaitTimeout) {
            /** @Then no process should be left following its logs */
            self::assertFalse(DockerExecutable::followsLogs());
        }
    }

    public function testWaitWhenHttpAnswerIsSuccessfulThenTheContainerIsReady(): void
    {
        /** @Given a wait for a successful HTTP answer */
        $wait = ContainerWaitForCondition::untilSatisfied(
            condition: HttpSuccessful::at(path: '/health?full=1', portOnContainer: 80)
        );

        /** @And the server refuses the connection, closes it, then answers with a failure */
        SocketMock::refuse();
        SocketMock::closeAtOnce();
        SocketMock::answer(response: "HTTP/1.1 503 Service Unavailable\r\n\r\n");

        /** @And it finally answers with success */
        SocketMock::answer(response: "HTTP/1.1 204 No Content\r\n\r\n");

        /** @When the container is started */
        $this->container->withWaitAfterStarted(wait: $wait)->run();

        /** @Then the wait should end on the successful answer to the requested path */
        self::assertSame(0.75, ClockMock::elapsedInSeconds());
        self::assertSame(
            "GET /health?full=1 HTTP/1.1\r\nHost: 127.0.0.1:49153\r\nConnection: close\r\n\r\n",
            SocketMock::requested()
        );
        self::assertSame([1.0, 1.0, [5, 0], 1.0, [5, 0], 1.0, [5, 0]], SocketMock::timeouts());
    }

    public function testWaitWhenContainerIsReadyThenItsLogsAreNoLongerFollowed(): void
    {
        /** @Given a Docker client that follows the logs of a container that keeps running */
        DockerExecutable::replaceWith(script: sprintf(
            <<<'SHELL'
                case "$1" in
                    create)  echo '%s' ;;
                    inspect) echo '%s' ;;
                    logs)    [ "$2" = --follow ] && echo $$ > "$0.follower" && exec sleep 5 ;;
                    exec)    [ -s "$0.follower" ] ;;
                esac
                SHELL,
            InspectResponseFixture::containerId(),
            json_encode([InspectResponseFixture::build()])
        ));

        /** @And a wait for a command that succeeds once the logs are followed */
        $wait = ContainerWaitForCondition::untilSatisfied(condition: CommandSuccessful::running(commands: ['true']));

        /** @When the container is started */
        GenericDockerContainer::from(image: 'alpine:latest')->withWaitAfterStarted(wait: $wait)->run();

        /** @Then no process should be left following its logs */
        self::assertFalse(DockerExecutable::followsLogs());
    }

    #[DataProvider('limitsDataProvider')]
    public function testWaitWhenCommandHasALimitOfItsOwnThenTheSmallerOneApplies(
        int $limit,
        int $commandTimeout,
        int $readinessTimeout
    ): void {
        /** @Given a limit for the commands of the container */
        $container = $this->container->withCommandTimeout(timeout: Duration::fromSeconds(seconds: $commandTimeout));

        /** @And the logs carry the awaited message */
        $this->client->withDockerLogsResponse(output: 'ready');

        /** @When the container is started and its logs are awaited */
        $container
            ->withReadiness(
                timeout: Duration::fromSeconds(seconds: $readinessTimeout),
                condition: LogMessageWritten::containing(message: 'ready')
            )
            ->withReadiness(
                timeout: Duration::fromSeconds(seconds: $readinessTimeout),
                condition: CommandSuccessful::running(commands: ['true'])
            )
            ->run();

        /** @Then the smaller of the two limits should apply to the logs and to the command */
        self::assertSame([$limit, $limit], array_slice($this->client->getRequestedTimeouts(), -2));
    }

    public function testWaitWhenConditionIsNeverSatisfiedThenContainerWaitTimeout(): void
    {
        /** @Given a wait for a message the logs never carry, with the default timeout */
        $wait = ContainerWaitForCondition::untilSatisfied(condition: LogMessageWritten::containing(message: 'ready'));

        /** @Then a timeout exception carrying thirty seconds should be thrown */
        $this->expectException(ContainerWaitTimeout::class);
        $this->expectExceptionMessage('Container readiness check timed out after <30> seconds.');

        /** @When the container is started */
        $this->container->withWaitAfterStarted(wait: $wait)->run();
    }

    #[DataProvider('unsuccessfulAnswersDataProvider')]
    public function testWaitWhenHttpAnswerIsNotSuccessfulThenContainerWaitTimeout(string $answer): void
    {
        /** @Given a wait for a successful HTTP answer that allows a single check */
        $wait = ContainerWaitForCondition::untilSatisfied(
            condition: HttpSuccessful::at(path: '/', portOnContainer: 80)
        )->withTimeout(timeout: Duration::zero());

        /** @And the server answers with the given text */
        SocketMock::answer(response: $answer);

        /** @Then a timeout exception should be thrown */
        $this->expectException(ContainerWaitTimeout::class);

        /** @When the container is started */
        $this->container->withWaitAfterStarted(wait: $wait)->run();
    }

    public function testWaitWhenItEndsThenTheCommandsThatFollowAreNoLongerLimited(): void
    {
        /** @Given a container that was awaited */
        $started = $this->container
            ->withReadiness(
                timeout: Duration::fromSeconds(seconds: 5),
                condition: CommandSuccessful::running(commands: ['true'])
            )
            ->run();

        /** @When a command runs inside it */
        $started->executeAfterStarted(commands: ['import']);

        /** @Then only the command of the wait should have received its limit */
        self::assertSame([5], array_slice($this->client->getRequestedTimeouts(), 1));
    }

    public function testWaitWhenAConditionRaisesAnotherFailureThenItIsNotSwallowed(): void
    {
        /** @Given a condition that raises a failure of its own */
        $condition = $this->createStub(ContainerCondition::class);
        $condition->method('isSatisfiedBy')->willThrowException(new PortNotMapped(name: 'own', portOnContainer: 1));

        /** @Then that failure should be thrown */
        $this->expectException(PortNotMapped::class);

        /** @When the container is started */
        $this->container
            ->withWaitAfterStarted(wait: ContainerWaitForCondition::untilSatisfied(condition: $condition))
            ->run();
    }

    public function testWaitWhenTimeoutElapsesThenTheFailureCarriesTheLastLogLines(): void
    {
        /** @Given a wait for a command that never succeeds */
        $wait = ContainerWaitForCondition::untilSatisfied(condition: CommandSuccessful::running(commands: ['true']))
            ->withTimeout(timeout: Duration::zero());

        /** @And the command fails */
        $this->client->withDockerExecuteResponse(output: 'refused', isSuccessful: false);

        /** @And the logs hold more than twenty lines, some of them empty */
        $this->client->withDockerLogsResponse(output: sprintf("0\n1%s19\n", str_repeat("\n", 19)));

        /** @Then the failure should name the container and carry the last twenty lines */
        $this->expectException(ContainerWaitTimeout::class);
        $this->expectExceptionMessage(sprintf(
            'Container readiness check timed out after <0> seconds. Last log lines of container <awaited>: <1%s19>.',
            str_repeat("\n", 19)
        ));

        /** @When the container is started */
        $this->container->withWaitAfterStarted(wait: $wait)->run();
    }

    public function testWaitWhenPatternCannotBeAppliedToTheLogsYetThenTheWaitGoesOn(): void
    {
        /** @Given a wait for a pattern that reads the logs as UTF-8 */
        $wait = ContainerWaitForCondition::untilSatisfied(condition: LogMessageWritten::matching(pattern: '/olá/u'));

        /** @And the logs end in the middle of a character at first */
        $this->client->withDockerLogsResponse(output: "ol\xc3");

        /** @And they carry the whole message afterward */
        $this->client->withDockerLogsResponse(output: "olá\n");

        /** @When the container is started */
        $this->container->withWaitAfterStarted(wait: $wait)->run();

        /** @Then the wait should end once the message is whole */
        self::assertSame(0.25, ClockMock::elapsedInSeconds());
    }

    public function testWaitWhenPatternIsNotARegularExpressionThenLogPatternInvalid(): void
    {
        /** @Given a wait for a pattern written without delimiters */
        $wait = ContainerWaitForCondition::untilSatisfied(condition: LogMessageWritten::matching(pattern: 'ready'));

        /** @Then an exception naming the pattern should be thrown */
        $this->expectException(LogPatternInvalid::class);
        $this->expectExceptionMessage(
            'Log pattern <ready> is not a valid regular expression. Write its delimiters too, as in </ready/>.'
        );

        /** @When the container is started */
        $this->container->withWaitAfterStarted(wait: $wait)->run();
    }

    public function testWaitWhenContainerIsNotInspectableThenContainerNotInspectable(): void
    {
        /** @Given a wait for the health check of the image */
        $wait = ContainerWaitForCondition::untilSatisfied(condition: HealthCheckPassing::ofImage());

        /** @And a container the library did not start */
        $started = $this->createStub(ContainerStarted::class);
        $started->method('getName')->willReturn('foreign');

        /** @Then an exception naming the container should be thrown */
        $this->expectException(ContainerNotInspectable::class);
        $this->expectExceptionMessage(
            'Container <foreign> does not implement <TinyBlocks\DockerContainer\InspectableContainer>'
        );

        /** @When the condition is awaited on it */
        $wait->waitAfter(containerStarted: $started);
    }

    public function testWaitWhenSharedContainerStopsThenContainerStoppedUnexpectedly(): void
    {
        /** @Given a wait for a command that never succeeds */
        $wait = ContainerWaitForCondition::untilSatisfied(condition: CommandSuccessful::running(commands: ['true']));

        /** @And a shared container that is handed over running */
        $started = $this->container->runIfNotExists();

        /** @And the command fails */
        $this->client->withDockerExecuteResponse(output: 'not running', isSuccessful: false);

        /** @And the container has stopped meanwhile */
        $this->client->withDockerInspectResponse(inspectResult: InspectResponseFixture::build(status: 'exited'));

        /** @Then an exception telling that the container stopped should be thrown */
        $this->expectException(ContainerStoppedUnexpectedly::class);

        /** @When the condition is awaited on it */
        $wait->waitAfter(containerStarted: $started);
    }

    public function testWaitWhenDockerIsOutOfReachThenTheContainerIsNotTakenAsStopped(): void
    {
        /** @Given a wait for a command to succeed inside the container */
        $wait = ContainerWaitForCondition::untilSatisfied(condition: CommandSuccessful::running(commands: ['true']));

        /** @And the command fails once before it succeeds */
        $this->client->withDockerExecuteResponse(output: 'refused', isSuccessful: false);
        $this->client->withDockerExecuteResponse(output: '');

        /** @And Docker cannot be reached in between */
        $this->client->withFailedDockerInspectResponse(output: 'dial tcp: lookup docker: no such host');

        /** @When the container is started */
        $this->container->withWaitAfterStarted(wait: $wait)->run();

        /** @Then the wait should have gone on until the command succeeded */
        self::assertSame(0.25, ClockMock::elapsedInSeconds());
    }

    #[DataProvider('liveStatusesDataProvider')]
    public function testWaitWhenContainerIsNotRunningButHasNotStoppedThenTheWaitGoesOn(string $status): void
    {
        /** @Given a wait for a command */
        $wait = ContainerWaitForCondition::untilSatisfied(condition: CommandSuccessful::running(commands: ['true']));

        /** @And the command fails once */
        $this->client->withDockerExecuteResponse(output: 'not running', isSuccessful: false);

        /** @And the container has the given status in between */
        $this->client->withDockerInspectResponse(inspectResult: InspectResponseFixture::build(status: $status));

        /** @When the container is started */
        $this->container->withWaitAfterStarted(wait: $wait)->run();

        /** @Then the condition should have been checked again */
        self::assertSame(0.25, ClockMock::elapsedInSeconds());
    }

    public function testWaitWhenLogsAreBeingFollowedThenTheContainerIsNotInspectedAgain(): void
    {
        /** @Given a Docker client that follows the logs of a running container */
        DockerExecutable::replaceWith(script: sprintf(
            <<<'SHELL'
                case "$1" in
                    create)  echo '%s' ;;
                    inspect) echo '%s' ;;
                    logs)    exec sleep 5 ;;
                    exec)    [ "$(grep -c exec "$0.calls")" -ge 3 ] ;;
                esac
                SHELL,
            InspectResponseFixture::containerId(),
            json_encode([InspectResponseFixture::build()])
        ));

        /** @And a wait for a command that succeeds at the third check */
        $wait = ContainerWaitForCondition::untilSatisfied(condition: CommandSuccessful::running(commands: ['true']));

        /** @When the container is started */
        GenericDockerContainer::from(image: 'alpine:latest')->withWaitAfterStarted(wait: $wait)->run();

        /** @Then it should have been inspected only once, when it was handed over */
        self::assertCount(1, array_keys(DockerExecutable::calls(), 'inspect'));
    }

    public function testWaitWhenReadinessIsLongerThanTheClientDefaultThenTheDefaultApplies(): void
    {
        /** @Given the logs carry the awaited message */
        $this->client->withDockerLogsResponse(output: 'ready');

        /** @When the container is started and its logs are awaited for a longer time than a command may take */
        $this->container
            ->withReadiness(
                timeout: Duration::fromSeconds(seconds: 90),
                condition: LogMessageWritten::containing(message: 'ready')
            )
            ->withReadiness(
                timeout: Duration::fromSeconds(seconds: 90),
                condition: CommandSuccessful::running(commands: ['true'])
            )
            ->run();

        /** @Then the logs and the command should keep the default limit of a command */
        self::assertSame([60, 60], array_slice($this->client->getRequestedTimeouts(), -2));
    }

    #[DataProvider('nestedLimitsDataProvider')]
    public function testWaitWhenCheckWaitsForAnotherConditionThenTheEarlierDeadlineApplies(
        int $inner,
        int $outer,
        array $limits
    ): void {
        /** @Given a condition that waits for a command before it runs one of its own */
        $condition = new readonly class ($inner) implements ContainerCondition {
            public function __construct(private int $seconds)
            {
            }

            public function isSatisfiedBy(InspectableContainer $container): bool
            {
                ContainerWaitForCondition::untilSatisfied(condition: CommandSuccessful::running(commands: ['inner']))
                    ->withTimeout(timeout: Duration::fromSeconds(seconds: $this->seconds))
                    ->waitAfter(containerStarted: $container);

                return $container->executeAfterStarted(commands: ['outer'])->isSuccessful();
            }
        };

        /** @When the container is started and the condition is awaited */
        $this->container->withReadiness(timeout: Duration::fromSeconds(seconds: $outer), condition: $condition)->run();

        /** @Then no command should have received more than the wait around it has left */
        self::assertSame($limits, array_slice($this->client->getRequestedTimeouts(), 1));
    }

    public function testWaitWhenContainerIsAlreadyRemovedThenTheFailureTellsHowToKeepItsLogs(): void
    {
        /** @Given a wait for a command that never succeeds */
        $wait = ContainerWaitForCondition::untilSatisfied(condition: CommandSuccessful::running(commands: ['true']));

        /** @And the command fails */
        $this->client->withDockerExecuteResponse(output: 'No such container', isSuccessful: false);

        /** @And Docker no longer knows the container */
        $this->client->withFailedDockerInspectResponse(output: 'error: no such object: 6acae5967be0');

        /** @And its logs are gone */
        $this->client->withDockerLogsResponse(output: 'No such container', isSuccessful: false);

        /** @Then the failure should name the option that keeps the logs */
        $this->expectException(ContainerStoppedUnexpectedly::class);
        $this->expectExceptionMessage(
            'Container <awaited> stopped before it was ready. Use withoutAutoRemove() to keep its logs.'
        );

        /** @When the container is started */
        $this->container->withWaitAfterStarted(wait: $wait)->run();
    }

    public function testWaitWhenTimeoutElapsesAndLogsCannotBeReadThenTheTimeoutIsStillRaised(): void
    {
        /** @Given a wait for a command that never succeeds */
        $wait = ContainerWaitForCondition::untilSatisfied(condition: CommandSuccessful::running(commands: ['true']))
            ->withTimeout(timeout: Duration::zero());

        /** @And the command fails */
        $this->client->withDockerExecuteResponse(output: 'refused', isSuccessful: false);

        /** @And the logs cannot be read */
        $this->client->withDockerLogsResponse(output: 'permission denied', isSuccessful: false);

        /** @Then the failure should be the timeout alone */
        $this->expectException(ContainerWaitTimeout::class);
        $this->expectExceptionMessageMatches('/^Container readiness check timed out after <0> seconds\.$/');

        /** @When the container is started */
        $this->container->withWaitAfterStarted(wait: $wait)->run();
    }

    public function testWaitWhenTimeoutElapsesWithoutLogsThenTheFailureTellsThatNoneWereRead(): void
    {
        /** @Given a wait for a message the logs never carry */
        $wait = ContainerWaitForCondition::untilSatisfied(condition: LogMessageWritten::containing(message: 'ready'));

        /** @Then the failure should tell that no log lines were read */
        $this->expectException(ContainerWaitTimeout::class);
        $this->expectExceptionMessage(
            'Container readiness check timed out after <30> seconds. No log lines were read from container <awaited>.'
        );

        /** @When the container is started */
        $this->container->withWaitAfterStarted(wait: $wait)->run();
    }

    public function testWaitForDependencyWhenContainerCannotBeWatchedThenTheConditionIsPolled(): void
    {
        /** @Given a readiness condition that holds on the second check */
        $condition = $this->createStub(ContainerReady::class);
        $condition->method('isReady')->willReturnOnConsecutiveCalls(false, true);

        /** @When it is awaited on a container the library did not start */
        ContainerWaitForDependency::untilReady(condition: $condition)
            ->waitAfter(containerStarted: $this->createStub(ContainerStarted::class));

        /** @Then the condition should be polled until it holds */
        self::assertSame(0.25, ClockMock::elapsedInSeconds());
    }

    public function testWaitWhenContainerStopsWithLongLogsThenOnlyTheLastTwentyLinesAreCarried(): void
    {
        /** @Given a wait for a command that never succeeds */
        $wait = ContainerWaitForCondition::untilSatisfied(condition: CommandSuccessful::running(commands: ['true']));

        /** @And the command fails */
        $this->client->withDockerExecuteResponse(output: 'not running', isSuccessful: false);

        /** @And the container has stopped */
        $this->client->withDockerInspectResponse(inspectResult: InspectResponseFixture::build(status: 'exited'));

        /** @And its logs hold twenty-one lines */
        $this->client->withDockerLogsResponse(output: implode("\n", range(1, 21)));

        /** @Then the failure should carry the last twenty of them */
        $this->expectException(ContainerStoppedUnexpectedly::class);
        $this->expectExceptionMessage(sprintf('Last log lines: <%s>.', implode("\n", range(2, 21))));

        /** @When the container is started */
        $this->container->withWaitAfterStarted(wait: $wait)->run();
    }

    public function testWaitWhenTimeoutElapsesThenOnlyTheLastLogsAreReadFromTheDockerExecutable(): void
    {
        /** @Given a docker executable whose logs tell what was asked of them, on both outputs */
        DockerExecutable::replaceWith(script: sprintf(
            <<<'SHELL'
                case "$1" in
                    create)  echo '%s' ;;
                    inspect) echo '%s' ;;
                    logs)    echo "$@"; echo failing >&2 ;;
                    exec)    exit 1 ;;
                esac
                SHELL,
            InspectResponseFixture::containerId(),
            json_encode([InspectResponseFixture::build(hostname: 'awaited')])
        ));

        /** @And a wait for a command that never succeeds */
        $wait = ContainerWaitForCondition::untilSatisfied(condition: CommandSuccessful::running(commands: ['true']))
            ->withTimeout(timeout: Duration::zero());

        /** @Then the failure should carry the end of the logs, not all of them */
        $this->expectException(ContainerWaitTimeout::class);
        $this->expectExceptionMessage("container <awaited>: <logs --tail 100 6acae5967be0\nfailing>.");

        /** @When the container is started */
        GenericDockerContainer::from(image: 'alpine:latest')
            ->withName(name: 'awaited')
            ->withWaitAfterStarted(wait: $wait)
            ->run();
    }

    public function testWaitForDependencyWhenAppliedAfterStartAndContainerStopsThenItFailsAtOnce(): void
    {
        /** @Given a readiness condition that never holds */
        $condition = $this->createStub(ContainerReady::class);
        $condition->method('isReady')->willReturn(false);

        /** @And the container has stopped */
        $this->client->withDockerInspectResponse(inspectResult: InspectResponseFixture::build(status: 'exited'));

        /** @Then an exception telling that the container stopped should be thrown */
        $this->expectException(ContainerStoppedUnexpectedly::class);

        /** @When the container is started with the condition polled after the start */
        $this->container
            ->withWaitAfterStarted(wait: ContainerWaitForDependency::untilReady(condition: $condition))
            ->run();
    }

    public function testWaitWhenContainerStopsBetweenTwoReadingsThenContainerStoppedUnexpectedly(): void
    {
        /** @Given a container that is running at the first reading */
        $this->client->withDockerInspectResponse(inspectResult: InspectResponseFixture::build());

        /** @And that has stopped at the second one */
        $this->client->withDockerInspectResponse(inspectResult: InspectResponseFixture::build(status: 'exited'));
        $this->client->withDockerInspectResponse(inspectResult: InspectResponseFixture::build(status: 'exited'));

        /** @Then an exception telling that the container stopped should be thrown */
        $this->expectException(ContainerStoppedUnexpectedly::class);

        /** @When it is started and awaited until it runs */
        $this->container
            ->withWaitAfterStarted(
                wait: ContainerWaitForCondition::untilSatisfied(condition: ContainerRunning::create())
            )
            ->run();
    }

    public static function limitsDataProvider(): array
    {
        return [
            'Shorter readiness'      => ['limit' => 5, 'commandTimeout' => 20, 'readinessTimeout' => 5],
            'Shorter command'        => ['limit' => 5, 'commandTimeout' => 5, 'readinessTimeout' => 20],
            'Command without limit'  => ['limit' => 20, 'commandTimeout' => 0, 'readinessTimeout' => 20],
            'Readiness without time' => ['limit' => 1, 'commandTimeout' => 20, 'readinessTimeout' => 0],
            'Readiness without end'  => ['limit' => 20, 'commandTimeout' => 20, 'readinessTimeout' => PHP_INT_MAX],
            'Both without end'       => [
                'limit'            => 1_000_000_000,
                'commandTimeout'   => 0,
                'readinessTimeout' => PHP_INT_MAX
            ]
        ];
    }

    public static function nestedLimitsDataProvider(): array
    {
        return [
            'Inner wait is shorter' => ['inner' => 3, 'outer' => 10, 'limits' => [3, 10]],
            'Outer wait is shorter' => ['inner' => 40, 'outer' => 5, 'limits' => [5, 5]]
        ];
    }

    public static function liveStatusesDataProvider(): array
    {
        return [
            'Paused'     => ['status' => 'paused'],
            'Created'    => ['status' => 'created'],
            'Running'    => ['status' => 'running'],
            'Restarting' => ['status' => 'restarting']
        ];
    }

    public static function requestedPathsDataProvider(): array
    {
        return [
            'Empty'                => ['path' => '', 'target' => '/'],
            'Query alone'          => ['path' => '?probe=1', 'target' => '/?probe=1'],
            'Whole address'        => ['path' => 'HTTP://awaited/health', 'target' => 'HTTP://awaited/health'],
            'Leading slash'        => ['path' => '/health', 'target' => '/health'],
            'Address in the query' => ['path' => 'health?to=http://a', 'target' => '/health?to=http://a'],
            'Without a slash'      => ['path' => 'health', 'target' => '/health']
        ];
    }

    public static function stoppedStatusesDataProvider(): array
    {
        return [
            'Dead'     => ['status' => 'dead'],
            'Exited'   => ['status' => 'exited'],
            'Removing' => ['status' => 'removing']
        ];
    }

    public static function unsuccessfulAnswersDataProvider(): array
    {
        return [
            'Redirect'        => ['answer' => "HTTP/1.1 301 Moved Permanently\r\n"],
            'Four digits'     => ['answer' => "HTTP/1.1 2000 Unknown\r\n"],
            'Not HTTP'        => ['answer' => "ERR HTTP/1.1 200 OK\r\n"],
            'Success as text' => ['answer' => "HTTP/1.1 500 200\r\n"]
        ];
    }
}
