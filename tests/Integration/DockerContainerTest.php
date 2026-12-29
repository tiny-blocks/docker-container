<?php

declare(strict_types=1);

namespace Test\TinyBlocks\DockerContainer\Integration;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use TinyBlocks\DockerContainer\Exceptions\ContainerExitUnsuccessful;
use TinyBlocks\DockerContainer\Exceptions\ContainerNotReusable;
use TinyBlocks\DockerContainer\Exceptions\ContainerStoppedUnexpectedly;
use TinyBlocks\DockerContainer\Exceptions\ContainerWaitTimeout;
use TinyBlocks\DockerContainer\FlywayDockerContainer;
use TinyBlocks\DockerContainer\GenericDockerContainer;
use TinyBlocks\DockerContainer\MySQL\MySQLContainerStarted;
use TinyBlocks\DockerContainer\MySQLDockerContainer;
use TinyBlocks\DockerContainer\Waits\Conditions\CommandSuccessful;
use TinyBlocks\DockerContainer\Waits\Conditions\ContainerRunning;
use TinyBlocks\DockerContainer\Waits\Conditions\LogMessageWritten;
use TinyBlocks\DockerContainer\Waits\ContainerWaitForCondition;
use TinyBlocks\DockerContainer\Waits\ContainerWaitForTime;
use TinyBlocks\Time\Duration;

final class DockerContainerTest extends TestCase
{
    private const string ROOT = 'xpto';
    private const string DATABASE = 'test_adm';
    private const string FOREIGN_NETWORK = 'foreign-run-%s';

    private static MySQLDockerContainer $mySQL;

    private static MySQLContainerStarted $mySQLStarted;

    public static function setUpBeforeClass(): void
    {
        $template = 'test-database-%s';

        self::$mySQL = MySQLDockerContainer::from(image: 'mysql:8.4')
            ->withName(name: sprintf($template, gethostname()))
            ->withNetwork(name: 'tiny-blocks')
            ->withDatabase(database: self::DATABASE)
            ->withPassword(password: self::ROOT)
            ->withTimezone(timezone: 'America/Sao_Paulo')
            ->withUsername(user: self::ROOT)
            ->withPortMapping(portOnHost: 0, portOnContainer: 3306)
            ->withGrantedHosts()
            ->withRootPassword(rootPassword: self::ROOT)
            ->withEphemeralStorage();

        self::$mySQLStarted = self::$mySQL->runIfNotExists();
    }

    protected function tearDown(): void
    {
        new Process(command: ['docker', 'network', 'rm', sprintf(self::FOREIGN_NETWORK, gethostname())])->run();
    }

    public function testMySQLWhenStartedThenAcceptsConnectionsToItsDatabase(): void
    {
        /** @Given the MySQL container shared by this test run */
        $environmentVariables = self::$mySQLStarted->getEnvironmentVariables();

        /** @When the address of the container is read */
        $address = self::$mySQLStarted->getAddress();

        /** @Then the container should expose MySQL and carry the configured database */
        self::assertSame(3306, $address->getPorts()->firstExposedPort());
        self::assertSame(self::DATABASE, $environmentVariables->getValueBy(key: 'MYSQL_DATABASE'));
    }

    public function testRunWhenContainerStopsAtOnceThenTheWaitForItToRunFails(): void
    {
        /** @Given a container that is awaited until it runs */
        $container = GenericDockerContainer::from(image: 'alpine:3.22')->withWaitAfterStarted(
            wait: ContainerWaitForCondition::untilSatisfied(condition: ContainerRunning::create())
        );

        /** @Then an exception telling that the container stopped should be thrown */
        $this->expectException(ContainerStoppedUnexpectedly::class);

        /** @When it runs a command that ends at once */
        $container->run(commands: ['true']);
    }

    public function testRunToCompletionWhenCommandSucceedsThenReturnsItsOutput(): void
    {
        /** @Given a container whose command prints a line and exits successfully */
        $container = GenericDockerContainer::from(image: 'alpine:3.22');

        /** @When the container runs to completion */
        $execution = $container->runToCompletion(
            timeout: Duration::fromSeconds(seconds: 60),
            commands: ['sh', '-c', 'echo completed']
        );

        /** @Then the outcome should carry what the container wrote */
        self::assertSame('completed', trim($execution->getOutput()));
    }

    public function testRemoveWhenAnUnusedNetworkBelongsToAnotherRunThenItIsKept(): void
    {
        /** @Given an unused network the library created for another run */
        new Process(command: [
            'docker',
            'network',
            'create',
            '--label',
            'tiny-blocks.docker-container=true',
            '--label',
            'tiny-blocks.docker-container.run=another-run',
            sprintf(self::FOREIGN_NETWORK, gethostname())
        ])->mustRun();

        /** @And a container of this run started on a network of its own */
        $started = GenericDockerContainer::from(image: 'alpine:3.22')
            ->withNetwork(name: sprintf('own-run-%s', gethostname()))
            ->run(commands: ['sleep', '60']);

        /** @When the container is removed */
        $started->remove();

        /** @Then the network of the other run should still exist */
        self::assertSame(
            0,
            new Process(command: ['docker', 'network', 'inspect', sprintf(self::FOREIGN_NETWORK, gethostname())])->run()
        );
    }

    public function testWaitWhenACommandHangsThenItIsGivenUpAtTheTimeout(): void
    {
        /** @Given a wait of two seconds for a command that hangs */
        $wait = ContainerWaitForCondition::untilSatisfied(
            condition: CommandSuccessful::running(commands: ['sleep', '50'])
        )->withTimeout(timeout: Duration::fromSeconds(seconds: 2));

        /** @And a container that is already running */
        $started = GenericDockerContainer::from(image: 'alpine:3.22')->run(commands: ['sleep', '60']);

        /** @And the moment the wait begins */
        $begin = hrtime(true);

        try {
            /** @When the container is awaited */
            $wait->waitAfter(containerStarted: $started);

            self::fail('ContainerWaitTimeout was expected.');
        } catch (ContainerWaitTimeout) {
            /** @Then the wait should end long before the command does */
            self::assertLessThan(30_000_000_000, (hrtime(true) - $begin));
        } finally {
            $started->remove();
        }
    }

    public function testRunIfNotExistsWhenCalledTwiceThenTheSameContainerIsReused(): void
    {
        /** @Given a container name unique to this test run */
        $name = sprintf('test-container-%s', gethostname());

        /** @And a container that sleeps once started */
        $container = GenericDockerContainer::from(image: 'alpine:3.22')
            ->withName(name: $name)
            ->withNetwork(name: 'tiny-blocks')
            ->withWaitBeforeRun(wait: ContainerWaitForTime::forDuration(duration: Duration::fromSeconds(seconds: 1)))
            ->withEnvironmentVariable(key: 'TEST', value: '123');

        /** @And the container started for the first time */
        $firstRun = $container->runIfNotExists(commands: ['sleep', '60']);

        /** @When the same container is asked for again */
        $secondRun = GenericDockerContainer::from(image: 'alpine:3.22')
            ->withName(name: $name)
            ->runIfNotExists();

        /** @Then the first run should be reused rather than restarted */
        self::assertTrue($secondRun->wasReused());
        self::assertSame($firstRun->getId(), $secondRun->getId());
        self::assertSame('123', $secondRun->getEnvironmentVariables()->getValueBy(key: 'TEST'));
    }

    public function testRunWhenFilesAreCopiedThenTheyExistBeforeTheContainerStarts(): void
    {
        /** @Given a directory holding a marker file */
        $template = '%s/Files';

        /** @And a container whose command exits at once unless the marker file is already present */
        $container = GenericDockerContainer::from(image: 'alpine:3.22')
            ->withNetwork(name: 'tiny-blocks')
            ->copyToContainer(pathOnHost: sprintf($template, __DIR__), pathOnContainer: '/copied');

        /** @And the container is started with that command */
        $started = $container->run(commands: ['sh', '-c', 'test -f /copied/marker.txt && sleep 60']);

        /** @And the container is removed when the test process exits */
        $started->stopOnShutdown();

        /** @When the marker file is looked up inside the running container */
        $lookup = $started->executeAfterStarted(commands: ['test', '-f', '/copied/marker.txt']);

        /** @Then the marker file should be in place */
        self::assertTrue($lookup->isSuccessful());
    }

    public function testCleanAndMigrateWhenMigrationIsSlowThenWaitsForFlywayToFinish(): void
    {
        /** @Given a migration directory whose migration sleeps longer than ten seconds */
        $template = '%s/Database/SlowMigrations';

        /** @And a Flyway container bound to the MySQL container with that slow migration */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine')
            ->withSource(container: self::$mySQL)
            ->withNetwork(name: 'tiny-blocks')
            ->withMigrations(pathOnHost: sprintf($template, __DIR__));

        /** @When Flyway cleans the schema and runs the slow migration */
        $flyway->cleanAndMigrate();

        /** @Then the table created by the slow migration should already hold its rows */
        self::assertCount(
            1,
            MySQLRepository::connectFrom(container: self::$mySQLStarted)->allRecordsFrom(table: 'slow')
        );
    }

    public function testCleanAndMigrateWhenMigrationsAreGivenThenDatabaseIsPopulated(): void
    {
        /** @Given a migration directory */
        $template = '%s/Database/Migrations';

        /** @And a Flyway container bound to the MySQL container */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine')
            ->withSource(container: self::$mySQL)
            ->withNetwork(name: 'tiny-blocks')
            ->withMigrations(pathOnHost: sprintf($template, __DIR__))
            ->withMigrationNamingValidation();

        /** @When Flyway cleans the schema and migrates it */
        $flyway->cleanAndMigrate();

        /** @Then the migrations should have populated the database */
        self::assertCount(
            10,
            MySQLRepository::connectFrom(container: self::$mySQLStarted)->allRecordsFrom(table: 'xpto')
        );
    }

    public function testRunWhenConditionsAreGivenThenEachHoldsOnceTheContainerIsReady(): void
    {
        /** @Given a container that takes a moment to write a message and to create a file */
        $container = GenericDockerContainer::from(image: 'alpine:3.22')
            ->withWaitAfterStarted(
                wait: ContainerWaitForCondition::untilSatisfied(
                    condition: LogMessageWritten::containing(message: 'listening')
                )
            )
            ->withWaitAfterStarted(
                wait: ContainerWaitForCondition::untilSatisfied(
                    condition: CommandSuccessful::running(commands: ['test', '-f', '/tmp/ready'])
                )
            );

        /** @When the container is started */
        $started = $container->run(
            commands: ['sh', '-c', 'sleep 1; echo listening >&2; sleep 1; touch /tmp/ready; exec sleep 60']
        );

        /** @Then it should be running, and its logs should carry the message */
        $started->stopOnShutdown();
        self::assertTrue($started->isRunning());
        self::assertSame("listening\n", $started->getLogs());
    }

    public function testRunWhenContainerStopsAtStartupThenTheFailureCarriesItsLogsAtOnce(): void
    {
        /** @Given a container that stops before the message it is waited for */
        $container = GenericDockerContainer::from(image: 'alpine:3.22')
            ->withWaitAfterStarted(
                wait: ContainerWaitForCondition::untilSatisfied(
                    condition: LogMessageWritten::containing(message: 'listening')
                )
            );

        /** @Then the failure should carry what the container wrote */
        $this->expectException(ContainerStoppedUnexpectedly::class);
        $this->expectExceptionMessage('Last log lines: <missing setting>.');

        /** @When the container is started */
        $container->run(commands: ['sh', '-c', 'sleep 1; echo missing setting >&2; sleep 1; exit 1']);
    }

    public function testRunIfNotExistsWhenContainerIsStoppedThenItIsNeitherReusedNorRemoved(): void
    {
        /** @Given a container that Docker keeps once it stops */
        $container = GenericDockerContainer::from(image: 'alpine:3.22')
            ->withName(name: sprintf('test-stopped-%s', gethostname()))
            ->withoutAutoRemove();

        /** @And the container is started */
        $started = $container->run(commands: ['sleep', '60']);

        /** @And it is removed at the end of the tests */
        $started->stopOnShutdown();

        /** @And it has stopped */
        $started->stop(gracePeriod: Duration::fromSeconds(seconds: 0));

        /** @Then an exception naming its status should be thrown */
        $this->expectException(ContainerNotReusable::class);
        $this->expectExceptionMessage('exists but is <exited>, so it cannot be reused.');

        /** @When a container of the same name is asked for */
        $container->runIfNotExists();
    }

    public function testRunToCompletionWhenCommandFailsThenContainerExitUnsuccessfulCarriesItsError(): void
    {
        /** @Given a container whose command reports an error and exits with a non-zero status */
        $container = GenericDockerContainer::from(image: 'alpine:3.22');

        /** @Then an exception carrying the error the container wrote should be thrown */
        $this->expectException(ContainerExitUnsuccessful::class);
        $this->expectExceptionMessageMatches('/Output: <migration failed>\.$/');

        /** @When the container runs to completion */
        $container->runToCompletion(
            timeout: Duration::fromSeconds(seconds: 60),
            commands: ['sh', '-c', 'echo "migration failed" >&2; exit 3']
        );
    }

    public function testCleanAndMigrateSchemasWhenSchemasAreGivenThenEachEndsAsCleanAndMigrateLeavesIt(): void
    {
        /** @Given a migration directory */
        $template = '%s/Database/Migrations';

        /** @And a Flyway container bound to the MySQL container */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine')
            ->withSource(container: self::$mySQL)
            ->withNetwork(name: 'tiny-blocks')
            ->withMigrations(pathOnHost: sprintf($template, __DIR__));

        /** @And a reference schema cleaned and migrated on its own */
        $flyway->withSchema(schema: 'reference_schema')->cleanAndMigrate();

        /** @When two schemas are cleaned and migrated in a single Flyway run */
        $flyway->cleanAndMigrateSchemas(schemas: ['first_schema', 'second_schema']);

        /** @Then each schema should hold the rows and the migration history of the reference schema */
        $template = implode(' ', [
            'SELECT version, description, type, checksum, success FROM `%1$s`.schema_history ORDER BY installed_rank;',
            'SELECT id FROM `%1$s`.xpto ORDER BY id'
        ]);
        $contents = array_map(
            static fn(string $schema): string => self::$mySQLStarted->executeAfterStarted(commands: [
                'env',
                'MYSQL_PWD=xpto',
                'mysql',
                '-N',
                '-B',
                '-uroot',
                '-h127.0.0.1',
                '-e',
                sprintf($template, $schema)
            ])->getOutput(),
            ['reference_schema', 'first_schema', 'second_schema']
        );
        self::assertStringContainsString("0001\tInsert xpto table\tSQL", $contents[0]);
        self::assertSame([$contents[0], $contents[0]], [$contents[1], $contents[2]]);
    }
}
