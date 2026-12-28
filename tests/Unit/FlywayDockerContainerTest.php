<?php

declare(strict_types=1);

namespace Test\TinyBlocks\DockerContainer\Unit;

use PHPUnit\Framework\TestCase;
use Test\TinyBlocks\DockerContainer\Models\InspectResponseFixture;
use TinyBlocks\DockerContainer\Exceptions\ContainerExitUnsuccessful;
use TinyBlocks\DockerContainer\Exceptions\ContainerWaitTimeout;
use TinyBlocks\DockerContainer\Exceptions\DockerCommandExecutionFailed;
use TinyBlocks\DockerContainer\Exceptions\SchemaListEmpty;
use TinyBlocks\DockerContainer\FlywayDockerContainer;
use TinyBlocks\DockerContainer\MySQLDockerContainer;
use TinyBlocks\Time\Duration;

final class FlywayDockerContainerTest extends TestCase
{
    private ClientMock $client;

    protected function setUp(): void
    {
        ClockMock::freeze();
        HostMock::outsideDocker();

        $this->client = new ClientMock();
    }

    protected function tearDown(): void
    {
        HostMock::reset();
        ClockMock::release();
    }

    public function testMigrateThenFlywayCleanIsNotEnabled(): void
    {
        /** @Given a Flyway container */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client);

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @When migrate is called */
        $flyway->migrate();

        /** @Then Flyway should keep its own default, which disables clean */
        self::assertStringNotContainsString('FLYWAY_CLEAN_DISABLED', $this->client->getExecutedCommandLines()[0]);
    }

    public function testWithNetworkThenFlywayJoinsTheNetwork(): void
    {
        /** @Given a Flyway container with a network */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client)
            ->withNetwork(name: 'test-network');

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @When migrate is called */
        $flyway->migrate();

        /** @Then the network should be created and joined */
        $commandLines = implode(PHP_EOL, $this->client->getExecutedCommandLines());
        self::assertStringContainsString('--network=test-network', $commandLines);
        $template = 'docker network create --label %1$s=true --label %1$s.run=%2$s-%3$d --label %1$s.runner=%2$s %4$s';
        self::assertStringContainsString(
            sprintf($template, 'tiny-blocks.docker-container', gethostname(), getmypid(), 'test-network'),
            $commandLines
        );
    }

    public function testWithTableThenOverridesTheHistoryTable(): void
    {
        /** @Given a MySQL container definition */
        $mySQL = DefinedMySQLContainer::definedWith(
            client: $this->client,
            database: 'test_db',
            hostname: 'custom-table-db'
        );

        /** @And a Flyway container with a table override and the MySQL source */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client)
            ->withTable(table: 'flyway_history')
            ->withSource(container: $mySQL);

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @When migrate is called */
        $flyway->migrate();

        /** @Then the overridden table should replace the default one */
        $commandLines = implode(PHP_EOL, $this->client->getExecutedCommandLines());
        self::assertStringContainsString('FLYWAY_TABLE=flyway_history', $commandLines);
        self::assertStringNotContainsString('FLYWAY_TABLE=schema_history', $commandLines);
    }

    public function testRepairThenRunsFlywayRepairToCompletion(): void
    {
        /** @Given a Flyway container */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client);

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @When repair is called */
        $flyway->repair();

        /** @Then Flyway should have been created with the repair command, run attached, and removed */
        self::assertSame(
            ['repair', 'docker start --attach 6acae5967be0', 'docker rm --force --volumes 6acae5967be0'],
            [
                array_last($this->client->getExecutedArguments()[0]),
                $this->client->getExecutedCommandLines()[1],
                $this->client->getExecutedCommandLines()[2]
            ]
        );
    }

    public function testMigrateThenRunsFlywayMigrateToCompletion(): void
    {
        /** @Given a Flyway container */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client);

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @When migrate is called */
        $flyway->migrate();

        /** @Then Flyway should have been created with the migrate command, run attached, and removed */
        self::assertSame(
            ['migrate', 'docker start --attach 6acae5967be0', 'docker rm --force --volumes 6acae5967be0'],
            [
                array_last($this->client->getExecutedArguments()[0]),
                $this->client->getExecutedCommandLines()[1],
                $this->client->getExecutedCommandLines()[2]
            ]
        );
    }

    public function testWithSchemaThenOverridesTheDetectedSchema(): void
    {
        /** @Given a MySQL container definition with database "original" */
        $mySQL = DefinedMySQLContainer::definedWith(
            client: $this->client,
            database: 'original',
            hostname: 'override-db'
        );

        /** @And a Flyway container with a schema override and the MySQL source */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client)
            ->withSchema(schema: 'custom_schema')
            ->withSource(container: $mySQL);

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @When migrate is called */
        $flyway->migrate();

        /** @Then the overridden schema should replace the detected one */
        $commandLines = implode(PHP_EOL, $this->client->getExecutedCommandLines());
        self::assertStringContainsString('FLYWAY_SCHEMAS=custom_schema', $commandLines);
        self::assertStringNotContainsString('FLYWAY_SCHEMAS=original', $commandLines);
    }

    public function testWithSourceThenSetsTheDefaultHistoryTable(): void
    {
        /** @Given a MySQL container definition */
        $mySQL = DefinedMySQLContainer::definedWith(
            client: $this->client,
            database: 'test_db',
            hostname: 'table-db'
        );

        /** @And a Flyway container with the MySQL source */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client)
            ->withSource(container: $mySQL);

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @When migrate is called */
        $flyway->migrate();

        /** @Then the history table should default to "schema_history" */
        self::assertStringContainsString(
            'FLYWAY_TABLE=schema_history',
            implode(PHP_EOL, $this->client->getExecutedCommandLines())
        );
    }

    public function testValidateThenRunsFlywayValidateToCompletion(): void
    {
        /** @Given a Flyway container */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client);

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @When validate is called */
        $flyway->validate();

        /** @Then Flyway should have been created with the validate command, run attached, and removed */
        self::assertSame(
            ['validate', 'docker start --attach 6acae5967be0', 'docker rm --force --volumes 6acae5967be0'],
            [
                array_last($this->client->getExecutedArguments()[0]),
                $this->client->getExecutedCommandLines()[1],
                $this->client->getExecutedCommandLines()[2]
            ]
        );
    }

    public function testWithConnectRetriesThenSetsTheNumberOfRetries(): void
    {
        /** @Given a Flyway container with connection retries */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client)
            ->withConnectRetries(retries: 10);

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @When migrate is called */
        $flyway->migrate();

        /** @Then the number of retries should be passed to Flyway */
        self::assertStringContainsString('FLYWAY_CONNECT_RETRIES=10', $this->client->getExecutedCommandLines()[0]);
    }

    public function testWithMigrationsThenCopiesThemBeforeFlywayStarts(): void
    {
        /** @Given a Flyway container with migrations */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client)
            ->withMigrations(pathOnHost: '/host/migrations');

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @When migrate is called */
        $flyway->migrate();

        /** @Then Flyway should point at the migrations, copied after creation and before the attached start */
        self::assertContains(
            'FLYWAY_LOCATIONS=filesystem:/flyway/migrations',
            $this->client->getExecutedArguments()[0]
        );
        self::assertSame(
            'docker cp /host/migrations 6acae5967be0:/flyway/migrations',
            $this->client->getExecutedCommandLines()[1]
        );
    }

    public function testMigrateThenFlywayStartsWithAJvmTunedForShortRuns(): void
    {
        /** @Given a Flyway container */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client);

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @When migrate is called */
        $flyway->migrate();

        /** @Then Flyway should start with the C1 compiler only and the serial collector */
        self::assertContains(
            'JAVA_ARGS=-XX:TieredStopAtLevel=1 -XX:+UseSerialGC',
            $this->client->getExecutedArguments()[0]
        );
    }

    public function testMigrateWhenFlywaySucceedsThenReturnsFlywayOutput(): void
    {
        /** @Given a Flyway container */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client);

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And Flyway exits successfully after applying the migrations */
        $this->client->withDockerAttachedStartResponse(output: 'Successfully applied 2 migrations');

        /** @When migrate is called */
        $execution = $flyway->migrate();

        /** @Then the outcome should carry the Flyway output */
        self::assertSame('Successfully applied 2 migrations', $execution->getOutput());
    }

    public function testWithCredentialsThenOverridesTheSourceCredentials(): void
    {
        /** @Given a MySQL container definition */
        $mySQL = DefinedMySQLContainer::definedWith(
            client: $this->client,
            database: 'app_database',
            hostname: 'credentials-db'
        );

        /** @And a Flyway container with the MySQL source and other credentials */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client)
            ->withSource(container: $mySQL)
            ->withCredentials(password: 'secret', username: 'admin');

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @When migrate is called */
        $flyway->migrate();

        /** @Then the overriding credentials should replace the root ones */
        $commandLines = implode(PHP_EOL, $this->client->getExecutedCommandLines());
        self::assertStringContainsString('FLYWAY_USER=admin', $commandLines);
        self::assertStringContainsString('FLYWAY_PASSWORD=secret', $commandLines);
        self::assertStringNotContainsString('FLYWAY_USER=root', $commandLines);
    }

    public function testMigrateWhenTimeoutIsGivenThenWaitsUpToThatTimeout(): void
    {
        /** @Given a Flyway container with a timeout of 45 seconds */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client)
            ->withTimeout(timeout: Duration::fromSeconds(seconds: 45));

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @When migrate is called */
        $flyway->migrate();

        /** @Then the wait for Flyway to exit should be bounded by the given timeout */
        self::assertSame([300, 45], $this->client->getRequestedTimeouts());
    }

    public function testWithEnvironmentVariableThenPassesTheFlywaySetting(): void
    {
        /** @Given a Flyway container with a placeholder setting */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client)
            ->withEnvironmentVariable(key: 'FLYWAY_PLACEHOLDERS_TENANT', value: 'acme');

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @When migrate is called */
        $flyway->migrate();

        /** @Then the setting should be passed to Flyway */
        self::assertStringContainsString(
            'FLYWAY_PLACEHOLDERS_TENANT=acme',
            $this->client->getExecutedCommandLines()[0]
        );
    }

    public function testWithSourceThenConfiguresJdbcUrlAndRootCredentials(): void
    {
        /** @Given a MySQL container definition */
        $mySQL = DefinedMySQLContainer::definedWith(
            client: $this->client,
            database: 'app_database',
            hostname: 'source-db'
        );

        /** @And a Flyway container with the MySQL source */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client)
            ->withSource(container: $mySQL);

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @When migrate is called */
        $flyway->migrate();

        /** @Then the Flyway container should carry the JDBC URL and the root credentials of the MySQL container */
        $commandLines = implode(PHP_EOL, $this->client->getExecutedCommandLines());
        self::assertStringContainsString('FLYWAY_URL=jdbc:mysql://source-db:3306/app_database', $commandLines);
        self::assertStringContainsString('FLYWAY_USER=root', $commandLines);
        self::assertStringContainsString('FLYWAY_PASSWORD=root', $commandLines);
    }

    public function testWithSourceThenMySQLIsNotStartedBeforeACommandRuns(): void
    {
        /** @Given a MySQL container definition */
        $mySQL = MySQLDockerContainer::from(image: 'mysql:8.4', client: $this->client)->withName(name: 'lazy-db');

        /** @And a Flyway container */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client);

        /** @When the MySQL container is set as the Flyway source */
        $flyway->withSource(container: $mySQL);

        /** @Then no Docker command should have been issued */
        self::assertSame([], $this->client->getExecutedArguments());
    }

    public function testMigrateWhenFlywayFailsThenFlywayContainerIsRemoved(): void
    {
        /** @Given a Flyway container */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client);

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And Flyway exits with a non-zero status */
        $this->client->withDockerAttachedStartResponse(output: 'ERROR: Unable to connect', isSuccessful: false);

        try {
            /** @When migrate is called */
            $flyway->migrate();
        } catch (ContainerExitUnsuccessful) {
            /** @Then the Flyway container should have been removed */
            self::assertSame(
                'docker rm --force --volumes 6acae5967be0',
                array_last($this->client->getExecutedCommandLines())
            );
        }
    }

    public function testWithSourceThenDetectsTheSchemaFromTheMySQLDatabase(): void
    {
        /** @Given a MySQL container definition with database "products" */
        $mySQL = DefinedMySQLContainer::definedWith(
            client: $this->client,
            database: 'products',
            hostname: 'schema-db'
        );

        /** @And a Flyway container with the MySQL source */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client)
            ->withSource(container: $mySQL);

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @When migrate is called */
        $flyway->migrate();

        /** @Then the target schema should be the MySQL database */
        self::assertStringContainsString(
            'FLYWAY_SCHEMAS=products',
            implode(PHP_EOL, $this->client->getExecutedCommandLines())
        );
    }

    public function testMigrateWhenTimeoutIsNotGivenThenWaitsUpToTwoMinutes(): void
    {
        /** @Given a Flyway container */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client);

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @When migrate is called */
        $flyway->migrate();

        /** @Then the wait for Flyway to exit should be bounded by 120 seconds */
        self::assertSame([300, 120], $this->client->getRequestedTimeouts());
    }

    public function testWithTimeoutThenLeavesTheOriginalDefinitionUntouched(): void
    {
        /** @Given a Flyway container */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client);

        /** @And a copy of it with a timeout of 45 seconds */
        $flyway->withTimeout(timeout: Duration::fromSeconds(seconds: 45));

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @When the original definition migrates */
        $flyway->migrate();

        /** @Then it should still wait up to the default timeout */
        self::assertSame([300, 120], $this->client->getRequestedTimeouts());
    }

    public function testWithMigrationNamingValidationThenEnablesTheValidation(): void
    {
        /** @Given a Flyway container with migration naming validation */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client)
            ->withMigrationNamingValidation();

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @When migrate is called */
        $flyway->migrate();

        /** @Then the validation should be enabled in Flyway */
        self::assertStringContainsString(
            'FLYWAY_VALIDATE_MIGRATION_NAMING=true',
            $this->client->getExecutedCommandLines()[0]
        );
    }

    public function testWithSourceThenFlywayIsCreatedWithoutPingingMySQLAgain(): void
    {
        /** @Given a MySQL container definition */
        $mySQL = DefinedMySQLContainer::definedWith(
            client: $this->client,
            database: 'app_database',
            hostname: 'ready-db'
        );

        /** @And a Flyway container with the MySQL source */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client)
            ->withSource(container: $mySQL);

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @When migrate is called */
        $flyway->migrate();

        /** @Then MySQL should be pinged once while it starts, with no second ping before Flyway is created */
        self::assertCount(
            1,
            array_filter(
                $this->client->getExecutedCommandLines(),
                static fn(string $commandLine): bool => str_contains($commandLine, 'mysqladmin ping')
            )
        );
    }

    public function testMigrateThenFlywayContainerIsNotRemovedByDockerOnItsOwn(): void
    {
        /** @Given a Flyway container */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client);

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @When migrate is called */
        $flyway->migrate();

        /** @Then the Flyway container should be created without automatic removal, so its exit is observed */
        self::assertNotContains('--rm', $this->client->getExecutedArguments()[0]);
    }

    public function testMigrateWhenTwoFlywayContainersRunThenEachHasItsOwnName(): void
    {
        /** @Given a Flyway container */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client);

        /** @And another Flyway container from the same image, as a parallel test run would create */
        $parallelFlyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client);

        /** @And the Docker daemon creates the container, for the first time */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the Docker daemon creates the container, for the second time */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the first Flyway container has migrated */
        $flyway->migrate();

        /** @When the other Flyway container migrates */
        $parallelFlyway->migrate();

        /** @Then each run should have created its container under a distinct name */
        self::assertNotSame(
            $this->client->getExecutedArguments()[0][5],
            $this->client->getExecutedArguments()[3][5]
        );
    }

    public function testWithSourceWhenMySQLIsReusedThenItsOwnDatabaseIsMigrated(): void
    {
        /** @Given a MySQL container definition with a database of its own */
        $mySQL = MySQLDockerContainer::from(image: 'mysql:8.4', client: $this->client)
            ->withName(name: 'shared-db')
            ->withDatabase(database: 'billing/2026');

        /** @And a container of that name, started with another database */
        $this->client->withDockerLookupResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'shared-db',
                environment: ['MYSQL_DATABASE=orders', 'MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @And a Flyway container with the MySQL source */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client)
            ->withSource(container: $mySQL);

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @When cleanAndMigrate is called */
        $flyway->cleanAndMigrate();

        /** @Then Flyway should clean and migrate the database of the definition */
        $commandLines = implode(PHP_EOL, $this->client->getExecutedCommandLines());
        self::assertStringContainsString('FLYWAY_URL=jdbc:mysql://shared-db:3306/billing/2026?', $commandLines);
        self::assertStringContainsString('FLYWAY_SCHEMAS=billing/2026 ', $commandLines);
    }

    public function testMigrateWhenFlywayOutlastsTimeoutThenContainerWaitTimeout(): void
    {
        /** @Given a Flyway container with a timeout of 45 seconds */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client)
            ->withTimeout(timeout: Duration::fromSeconds(seconds: 45));

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the attached run is interrupted when the timeout is reached */
        $this->client->withDockerAttachedStartException(
            exception: DockerCommandExecutionFailed::from(
                reason: 'The process exceeded the timeout of 45 seconds.',
                command: 'docker start --attach 6acae5967be0'
            )
        );

        /** @Then a timeout exception carrying the given timeout should be thrown */
        $this->expectException(ContainerWaitTimeout::class);
        $this->expectExceptionMessageMatches('/^Container <\w+> did not exit within <45> seconds\.$/');

        /** @When migrate is called */
        $flyway->migrate();
    }

    public function testCleanAndMigrateSchemasWhenNoSchemaIsGivenThenSchemaListEmpty(): void
    {
        /** @Given a Flyway container */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client);

        /** @Then an exception telling that the schema list is empty should be thrown */
        $this->expectException(SchemaListEmpty::class);
        $this->expectExceptionMessage('Schema list cannot be empty.');

        /** @When cleanAndMigrateSchemas is called without schemas */
        $flyway->cleanAndMigrateSchemas(schemas: []);
    }

    public function testCleanAndMigrateThenEnablesCleanAndRunsCleanFollowedByMigrate(): void
    {
        /** @Given a Flyway container */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client);

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @When cleanAndMigrate is called */
        $flyway->cleanAndMigrate();

        /** @Then Flyway should be created with clean enabled and the clean and migrate commands */
        self::assertStringEndsWith(
            '--env FLYWAY_CLEAN_DISABLED=false flyway/flyway:12-alpine clean migrate',
            $this->client->getExecutedCommandLines()[0]
        );
    }

    public function testMigrateWhenFlywayOutlastsTimeoutThenFlywayContainerIsRemoved(): void
    {
        /** @Given a Flyway container */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client);

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the attached run is interrupted when the timeout is reached */
        $this->client->withDockerAttachedStartException(
            exception: DockerCommandExecutionFailed::from(reason: 'timeout', command: 'docker start')
        );

        try {
            /** @When migrate is called */
            $flyway->migrate();
        } catch (ContainerWaitTimeout) {
            /** @Then the Flyway container still running should have been removed */
            self::assertSame(
                'docker rm --force --volumes 6acae5967be0',
                array_last($this->client->getExecutedCommandLines())
            );
        }
    }

    public function testMigrateWhenInsideDockerThenReaperStartsBeforeFlywayIsCreated(): void
    {
        /** @Given the code runs inside Docker */
        HostMock::insideDocker();

        /** @And a Flyway container */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client);

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @When migrate is called */
        $flyway->migrate();

        /** @Then the reaper should start before Flyway is created, so a killed run leaves nothing behind */
        $template = 'docker run --rm -d --name tiny-blocks-reaper-%s ';
        self::assertStringStartsWith(
            sprintf($template, gethostname()),
            $this->client->getExecutedCommandLines()[0]
        );
        self::assertStringStartsWith('docker create', $this->client->getExecutedCommandLines()[1]);
    }

    public function testCleanAndMigrateSchemasThenRunsOneFlywayContainerForEverySchema(): void
    {
        /** @Given a MySQL container definition */
        $mySQL = DefinedMySQLContainer::definedWith(
            client: $this->client,
            database: 'app_database',
            hostname: 'schemas-db'
        );

        /** @And a Flyway container with the MySQL source and a migrations directory */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client)
            ->withSource(container: $mySQL)
            ->withMigrations(pathOnHost: '/host/migrations');

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @When cleanAndMigrateSchemas is called with three schemas */
        $flyway->cleanAndMigrateSchemas(schemas: ['app_0', 'app_1', 'app_2']);

        /** @Then MySQL should be checked once, and Flyway created, copied, run and removed once for all schemas */
        $commandLines = $this->client->getExecutedCommandLines();
        self::assertSame(
            [
                'mysqladmin ping'       => 1,
                'docker create'         => 2,
                'docker cp'             => 1,
                'docker start --attach' => 1,
                'docker rm'             => 1
            ],
            [
                'mysqladmin ping'       => count(array_filter(
                    $commandLines,
                    static fn(string $line): bool => str_contains($line, 'mysqladmin ping')
                )),
                'docker create'         => count(array_filter(
                    $commandLines,
                    static fn(string $line): bool => str_starts_with($line, 'docker create')
                )),
                'docker cp'             => count(array_filter(
                    $commandLines,
                    static fn(string $line): bool => str_starts_with($line, 'docker cp')
                )),
                'docker start --attach' => count(array_filter(
                    $commandLines,
                    static fn(string $line): bool => str_starts_with($line, 'docker start --attach')
                )),
                'docker rm'             => count(array_filter(
                    $commandLines,
                    static fn(string $line): bool => str_starts_with($line, 'docker rm')
                ))
            ]
        );
    }

    public function testCleanAndMigrateSchemasThenEachSchemaIsCleanedAndMigratedInOrder(): void
    {
        /** @Given a Flyway container */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client);

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @When cleanAndMigrateSchemas is called with three schemas */
        $flyway->cleanAndMigrateSchemas(schemas: ['app', 'app_0', 'app_1']);

        /** @Then the shell of the Flyway image should run clean and migrate once per schema, in order */
        self::assertSame(
            [
                '-c',
                'set -e; for schema in "$@"; do FLYWAY_SCHEMAS="$schema" flyway clean migrate; done',
                'sh',
                'app',
                'app_0',
                'app_1'
            ],
            array_slice($this->client->getExecutedArguments()[0], -6)
        );
    }

    public function testMigrateWhenPullTimeoutIsGivenThenContainerCreationIsBoundedByIt(): void
    {
        /** @Given a Flyway container whose image may take up to ten minutes to pull */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client)
            ->withPullTimeout(timeout: Duration::fromSeconds(seconds: 600));

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @When migrate is called */
        $flyway->migrate();

        /** @Then the creation should be bounded by the pull timeout, and the run by the default timeout */
        self::assertSame([600, 120], $this->client->getRequestedTimeouts());
    }

    public function testMigrateWhenFlywayCannotBeCreatedThenDockerCommandExecutionFailed(): void
    {
        /** @Given a Flyway container */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client);

        /** @And the Docker daemon fails to create the Flyway container */
        $this->client->withDockerCreateResponse(output: 'pull access denied', isSuccessful: false);

        /** @Then the failure reported by Docker should be thrown */
        $this->expectException(DockerCommandExecutionFailed::class);
        $this->expectExceptionMessageMatches('/Reason: pull access denied/');

        /** @When migrate is called */
        $flyway->migrate();
    }

    public function testMigrateWhenFlywayOutlastsTimeoutThenTheInterruptedCommandIsItsCause(): void
    {
        /** @Given a Flyway container */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client);

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the attached run is interrupted while a migration runs */
        $interruption = DockerCommandExecutionFailed::from(
            reason: 'Output: <Migrating schema to version 2>.',
            command: 'docker start --attach 6acae5967be0'
        );
        $this->client->withDockerAttachedStartException(exception: $interruption);

        try {
            /** @When migrate is called */
            $flyway->migrate();
        } catch (ContainerWaitTimeout $timeout) {
            /** @Then the interruption should be kept as the cause */
            self::assertSame($interruption, $timeout->getPrevious());
        }
    }

    public function testCleanAndMigrateSchemasThenEnablesCleanAndReplacesTheFlywayEntrypoint(): void
    {
        /** @Given a Flyway container */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client);

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @When cleanAndMigrateSchemas is called */
        $flyway->cleanAndMigrateSchemas(schemas: ['app']);

        /** @Then the container should start the shell instead of Flyway, with clean enabled */
        $commandLine = $this->client->getExecutedCommandLines()[0];
        self::assertStringContainsString('--entrypoint sh ', $commandLine);
        self::assertStringContainsString('--env FLYWAY_CLEAN_DISABLED=false ', $commandLine);
    }

    public function testMigrateWhenFlywayFailsThenContainerExitUnsuccessfulCarriesFlywayError(): void
    {
        /** @Given a Flyway container */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client);

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And Flyway exits with a non-zero status after reporting the error */
        $this->client->withDockerAttachedStartResponse(
            output: "ERROR: Validate failed: Migrations invalid\n",
            isSuccessful: false
        );

        /** @Then an exception carrying the Flyway error should be thrown */
        $this->expectException(ContainerExitUnsuccessful::class);
        $this->expectExceptionMessageMatches(
            '/^Container <\w+> did not exit successfully\. Output: <ERROR: Validate failed: Migrations invalid>\.$/'
        );

        /** @When migrate is called */
        $flyway->migrate();
    }

    public function testMigrateWhenCommandTimeoutIsGivenThenTheCopyOfTheMigrationsIsBoundedByIt(): void
    {
        /** @Given a Flyway container with migrations and a command timeout of ten minutes */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client)
            ->withMigrations(pathOnHost: '/host/migrations')
            ->withCommandTimeout(timeout: Duration::fromSeconds(seconds: 600));

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @When migrate is called */
        $flyway->migrate();

        /** @Then the copy and the removal should carry it, while the creation and the run keep their own */
        self::assertSame([300, 600, 120, 600], $this->client->getRequestedTimeouts());
    }

    public function testCleanAndMigrateSchemasWhenTimeoutIsGivenThenWaitsUpToThatTimeoutPerSchema(): void
    {
        /** @Given a Flyway container that waits up to fifty seconds for each run */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client)
            ->withTimeout(timeout: Duration::fromSeconds(seconds: 50));

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @When cleanAndMigrateSchemas is called with three schemas */
        $flyway->cleanAndMigrateSchemas(schemas: ['app_0', 'app_1', 'app_2']);

        /** @Then the run should wait up to fifty seconds for each of the three schemas */
        self::assertSame([300, 150], $this->client->getRequestedTimeouts());
    }

    public function testWithEnvironmentVariableWhenJavaArgumentsAreGivenThenTheyReplaceTheTunedJvm(): void
    {
        /** @Given a Flyway container with its own JVM arguments */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client)
            ->withEnvironmentVariable(key: 'JAVA_ARGS', value: '-Xmx256m');

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @When migrate is called */
        $flyway->migrate();

        /** @Then the JVM arguments given should be the only ones Flyway receives */
        $javaArguments = array_values(array_filter(
            $this->client->getExecutedArguments()[0],
            static fn(string $argument): bool => str_starts_with($argument, 'JAVA_ARGS=')
        ));
        self::assertSame(['JAVA_ARGS=-Xmx256m'], $javaArguments);
    }

    public function testCleanAndMigrateSchemasWhenFlywayFailsForASchemaThenFlywayContainerIsRemoved(): void
    {
        /** @Given a Flyway container */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client);

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And Flyway exits with a non-zero status on the second schema */
        $this->client->withDockerAttachedStartResponse(
            output: "ERROR: Migration V0001 failed in app_1\n",
            isSuccessful: false
        );

        try {
            /** @When cleanAndMigrateSchemas is called */
            $flyway->cleanAndMigrateSchemas(schemas: ['app_0', 'app_1', 'app_2']);
        } catch (ContainerExitUnsuccessful) {
            /** @Then the Flyway container should have been removed */
            self::assertSame(
                'docker rm --force --volumes 6acae5967be0',
                array_last($this->client->getExecutedCommandLines())
            );
        }
    }

    public function testCleanAndMigrateSchemasWhenTimeoutIsNotGivenThenWaitsUpToTwoMinutesPerSchema(): void
    {
        /** @Given a Flyway container */
        $flyway = FlywayDockerContainer::from(image: 'flyway/flyway:12-alpine', client: $this->client);

        /** @And the Docker daemon creates the Flyway container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @When cleanAndMigrateSchemas is called with two schemas */
        $flyway->cleanAndMigrateSchemas(schemas: ['app_0', 'app_1']);

        /** @Then the creation should be bounded by the pull timeout, and the run by two minutes per schema */
        self::assertSame([300, 240], $this->client->getRequestedTimeouts());
    }
}
