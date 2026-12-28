<?php

declare(strict_types=1);

namespace Test\TinyBlocks\DockerContainer\Unit\Internal\Client;

use Infection\StreamWrapper\IncludeInterceptor;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Test\TinyBlocks\DockerContainer\Models\InspectResponseFixture;
use Test\TinyBlocks\DockerContainer\Unit\CommandMock;
use Test\TinyBlocks\DockerContainer\Unit\CommandWithTimeoutMock;
use Test\TinyBlocks\DockerContainer\Unit\DockerExecutable;
use TinyBlocks\DockerContainer\Exceptions\DockerCommandExecutionFailed;
use TinyBlocks\DockerContainer\Internal\Client\CommandLineDockerClient;
use TinyBlocks\DockerContainer\Internal\Containers\ContainerId;
use TinyBlocks\Time\Duration;

final class CommandLineDockerClientTest extends TestCase
{
    private CommandLineDockerClient $client;

    protected function setUp(): void
    {
        DockerExecutable::replaceWith(script: 'exit 0');

        $this->client = new CommandLineDockerClient();
    }

    protected function tearDown(): void
    {
        DockerExecutable::restore();
    }

    public function testExecuteWhenCommandSucceedsThenOutputIsReturned(): void
    {
        /** @Given a command that will succeed */
        $command = new CommandMock(command: 'echo Hello');

        /** @When the command is executed */
        $execution = $this->client->execute(command: $command);

        /** @Then the output should contain the expected result */
        self::assertTrue($execution->isSuccessful());
        self::assertStringContainsString('Hello', $execution->getOutput());
    }

    public function testReadLogsWhenDockerFailsThenTheFailureIsReturned(): void
    {
        /** @Given a docker executable that knows no such container */
        DockerExecutable::replaceWith(script: 'echo "No such container" >&2; exit 1');

        /** @When the logs are read */
        $execution = $this->client->readLogs(id: ContainerId::from(value: InspectResponseFixture::containerId()));

        /** @Then the execution should carry the failure */
        self::assertFalse($execution->isSuccessful());
        self::assertSame("No such container\n", $execution->getOutput());
    }

    public function testExecuteWhenCommandFailsThenErrorOutputIsReturned(): void
    {
        /** @Given a command that will fail */
        $command = new CommandMock(command: 'cat /nonexistent/file/path');

        /** @When the command is executed */
        $execution = $this->client->execute(command: $command);

        /** @Then the execution should indicate failure and carry the error output */
        self::assertFalse($execution->isSuccessful());
        self::assertStringContainsString('No such file or directory', $execution->getOutput());
    }

    #[RunInSeparateProcess]
    public function testFollowLogsWhenFilesAreInterceptedThenTheOutputIsRead(): void
    {
        /** @Given a docker executable that writes one line to each output */
        DockerExecutable::replaceWith(script: 'echo ready; echo listening >&2');

        /** @And a test tool that intercepts every file that PHP opens */
        IncludeInterceptor::intercept(__FILE__, __FILE__);
        IncludeInterceptor::enable();

        /** @When the logs are followed to the end */
        $execution = $this->client
            ->followLogs(id: ContainerId::from(value: InspectResponseFixture::containerId()))
            ->complete();

        /** @Then both lines should be in the output, in the order they were written */
        self::assertTrue($execution->isSuccessful());
        self::assertSame("ready\nlistening\n", $execution->getOutput());
    }

    public function testFollowLogsWhenCommandIsStillWritingThenTheStreamIsOpen(): void
    {
        /** @Given a docker executable that takes a while to end */
        DockerExecutable::replaceWith(script: 'exec sleep 3');

        /** @When the logs are followed */
        $stream = $this->client->followLogs(id: ContainerId::from(value: InspectResponseFixture::containerId()));

        /** @Then the stream should be open until it is closed */
        self::assertTrue($stream->isOpen());
        $stream->close();
    }

    public function testFollowLogsWhenStreamIsClosedThenNoTemporaryFileIsLeftBehind(): void
    {
        /** @Given the files that PHP holds open before, which it removes when they are closed */
        $before = get_resources('stream');

        /** @And the logs being followed */
        $stream = $this->client->followLogs(id: ContainerId::from(value: InspectResponseFixture::containerId()));

        /** @When the stream is closed */
        $stream->close();

        /** @Then no other file should be open */
        self::assertSame($before, get_resources('stream'));
    }

    public function testExecuteWhenFailureWritesOnlyToStandardOutputThenItIsReturned(): void
    {
        /** @Given a docker executable that reports its failure on the standard output */
        DockerExecutable::replaceWith(script: 'echo "3 tests failed"; echo >&2; exit 1');

        /** @When a command is executed */
        $execution = $this->client->execute(command: new CommandMock(command: 'docker start'));

        /** @Then the execution should carry the standard output */
        self::assertFalse($execution->isSuccessful());
        self::assertSame("3 tests failed\n", $execution->getOutput());
    }

    public function testExecuteWithTimeoutWhenCommandEndsWithinTimeoutThenItSucceeds(): void
    {
        /** @Given a command bounded by a timeout it does not reach */
        $command = new CommandWithTimeoutMock(command: 'sleep 0', timeout: Duration::fromSeconds(seconds: 5));

        /** @When the command is executed within its timeout */
        $execution = $this->client->executeWithTimeout(command: $command);

        /** @Then the execution should succeed */
        self::assertTrue($execution->isSuccessful());
    }

    public function testExecuteWithTimeoutWhenItElapsesThenTheFailureCarriesNoSecret(): void
    {
        /** @Given a docker executable that hangs */
        DockerExecutable::replaceWith(script: 'exec sleep 5');

        /** @And a command that carries environment values */
        $command = new CommandWithTimeoutMock(
            command: 'docker exec db env MYSQL_PWD=hunter2 app.token=hunter2 --flag=kept mysql',
            timeout: Duration::fromSeconds(seconds: 1)
        );

        try {
            /** @When the command is executed within one second */
            $this->client->executeWithTimeout(command: $command);
        } catch (DockerCommandExecutionFailed $failure) {
            /** @Then every value should be masked wherever the command is rendered */
            $rendered = "'docker' 'exec' 'db' 'env' 'MYSQL_PWD=***' 'app.token=***' '--flag=kept' 'mysql'";
            $template = 'Failed to execute command <%1$s> in Docker container. Reason: '
                . 'The process "%1$s" exceeded the timeout of 1 seconds. Output: <>.';
            self::assertSame(sprintf($template, $rendered), $failure->getMessage());
            self::assertNull($failure->getPrevious());
        }
    }

    public function testExecuteWhenCommandCannotStartThenDockerCommandExecutionFailed(): void
    {
        /** @Given a command without an executable */
        $command = new CommandMock(command: '');

        /** @Then a failure without any output should be thrown */
        $this->expectException(DockerCommandExecutionFailed::class);
        $this->expectExceptionMessageMatches("/^Failed to execute command <''> in Docker container\. Reason: [^<]+$/");

        /** @When the command is executed */
        $this->client->execute(command: $command);
    }

    public function testFollowLogsWhenContainerStillRunsThenClosingEndsTheCommandAtOnce(): void
    {
        /** @Given a docker executable that follows logs and ignores every signal it can */
        DockerExecutable::replaceWith(script: 'trap "" HUP INT QUIT FPE USR1 TERM; echo line; sleep 3; echo late');

        /** @And the logs being followed */
        $stream = $this->client->followLogs(id: ContainerId::from(value: InspectResponseFixture::containerId()));

        /** @And the moment before the stream is closed */
        $startedAt = hrtime(true);

        /** @When the stream is closed */
        $stream->close();

        /** @Then it should not have waited for the command to end */
        self::assertFalse($stream->isOpen());
        self::assertLessThan(1_500_000_000, (hrtime(true) - $startedAt));
    }

    public function testExecuteWhenFailureWritesToBothOutputsThenTheErrorOutputIsReturned(): void
    {
        /** @Given a docker executable that fails after writing to both outputs */
        DockerExecutable::replaceWith(script: 'echo progress; echo cause >&2; exit 1');

        /** @When a command is executed */
        $execution = $this->client->execute(command: new CommandMock(command: 'docker start'));

        /** @Then the execution should carry the error output only */
        self::assertSame("cause\n", $execution->getOutput());
    }

    public function testFollowLogsWhenContainerStopsThenTheStreamCarriesEverythingItWrote(): void
    {
        /** @Given a docker executable that follows logs until the container stops */
        DockerExecutable::replaceWith(script: 'echo "$@"; read -r line; echo fatal >&2');

        /** @And the logs being followed */
        $stream = $this->client->followLogs(id: ContainerId::from(value: InspectResponseFixture::containerId()));

        /** @When the stream is completed */
        $execution = $stream->complete();

        /** @Then it should carry everything the container wrote */
        $stream->close();
        self::assertSame("logs --follow 6acae5967be0\nfatal\n", $execution->getOutput());
    }

    public function testExecuteWithTimeoutWhenItElapsesThenTheFailureCarriesWhatWasWritten(): void
    {
        /** @Given a docker executable that writes its progress and then hangs */
        DockerExecutable::replaceWith(script: 'echo "Migrating to version 2"; exec sleep 5');

        /** @Then the failure should carry the progress */
        $this->expectException(DockerCommandExecutionFailed::class);
        $this->expectExceptionMessageMatches(
            '/exceeded the timeout of 1 seconds\. Output: <Migrating to version 2>\.$/'
        );

        /** @When a command is executed within one second */
        $this->client->executeWithTimeout(
            command: new CommandWithTimeoutMock(command: 'docker start', timeout: Duration::fromSeconds(seconds: 1))
        );
    }

    public function testReadLogsWhenContainerWritesToBothOutputsThenTheyAreReturnedInOrder(): void
    {
        /** @Given a docker executable that writes logs to both outputs */
        DockerExecutable::replaceWith(script: 'echo "$@"; echo first >&2; echo second; echo third >&2');

        /** @When the logs are read */
        $execution = $this->client->readLogs(id: ContainerId::from(value: InspectResponseFixture::containerId()));

        /** @Then the lines of both outputs should keep their order */
        self::assertTrue($execution->isSuccessful());
        self::assertSame("logs 6acae5967be0\nfirst\nsecond\nthird\n", $execution->getOutput());
    }

    public function testReadLogsWithTimeoutWhenItElapsesThenTheFailureCarriesWhatWasWritten(): void
    {
        /** @Given a docker executable that writes some logs and then hangs */
        DockerExecutable::replaceWith(script: 'echo booting >&2; exec sleep 5');

        /** @Then the failure should name the command and carry the logs read so far */
        $this->expectException(DockerCommandExecutionFailed::class);
        $this->expectExceptionMessageMatches(
            "/^Failed to execute command <'docker' 'logs' '6acae5967be0'> .*timeout of 1 seconds.*<booting>\.$/"
        );

        /** @When the logs are read within one second */
        $this->client->readLogsWithTimeout(
            id: ContainerId::from(value: InspectResponseFixture::containerId()),
            timeout: Duration::fromSeconds(seconds: 1)
        );
    }

    public function testExecuteWhenSuccessWritesToBothOutputsThenTheStandardOutputIsReturned(): void
    {
        /** @Given a docker executable that succeeds after writing a warning */
        DockerExecutable::replaceWith(script: 'echo warning >&2; echo outcome');

        /** @When a command is executed */
        $execution = $this->client->execute(command: new CommandMock(command: 'docker start'));

        /** @Then the execution should carry the standard output only */
        self::assertTrue($execution->isSuccessful());
        self::assertSame("outcome\n", $execution->getOutput());
    }

    public function testReadLastLogsWithTimeoutWhenItElapsesThenTheFailureCarriesWhatWasWritten(): void
    {
        /** @Given a docker executable that writes some logs and then hangs */
        DockerExecutable::replaceWith(script: 'echo booting >&2; exec sleep 5');

        /** @Then the failure should name the command and carry the logs read so far */
        $this->expectException(DockerCommandExecutionFailed::class);
        $this->expectExceptionMessageMatches(
            "/^Failed to execute command <'docker' 'logs' '--tail' '100' '6acae5967be0'> .*of 1 seconds.*<booting>\.$/"
        );

        /** @When the last logs are read within one second */
        $this->client->readLastLogsWithTimeout(
            id: ContainerId::from(value: InspectResponseFixture::containerId()),
            timeout: Duration::fromSeconds(seconds: 1)
        );
    }

    public function testExecuteWithTimeoutWhenCommandOutlastsTimeoutThenDockerCommandExecutionFailed(): void
    {
        /** @Given a command that outlasts its timeout */
        $command = new CommandWithTimeoutMock(command: 'sleep 5', timeout: Duration::fromSeconds(seconds: 1));

        /** @Then a failure naming the command and the exceeded timeout should be thrown */
        $this->expectException(DockerCommandExecutionFailed::class);
        $this->expectExceptionMessageMatches("/<'sleep' '5'>.*Reason: .*exceeded the timeout of 1 seconds/");

        /** @When the command is executed within its timeout */
        $this->client->executeWithTimeout(command: $command);
    }
}
