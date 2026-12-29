<?php

declare(strict_types=1);

namespace Test\TinyBlocks\DockerContainer\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Test\TinyBlocks\DockerContainer\Models\InspectResponseFixture;
use TinyBlocks\DockerContainer\Exceptions\ContainerStoppedUnexpectedly;
use TinyBlocks\DockerContainer\Exceptions\ContainerWaitTimeout;
use TinyBlocks\DockerContainer\Exceptions\DockerCommandExecutionFailed;
use TinyBlocks\DockerContainer\MySQL\MySQLContainerStarted;
use TinyBlocks\DockerContainer\MySQLDockerContainer;
use TinyBlocks\DockerContainer\Waits\Conditions\ContainerReady;
use TinyBlocks\DockerContainer\Waits\ContainerWaitForDependency;
use TinyBlocks\Time\Duration;

final class MySQLDockerContainerTest extends TestCase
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

    public function testStopWhenMySQLIsStartedThenStopIsSuccessful(): void
    {
        /** @Given a running MySQL container */
        $started = RunningMySQLContainer::startWith(
            client: $this->client,
            database: 'test_adm',
            hostname: 'stop-db',
            port: 3306
        );

        /** @And the Docker stop command succeeds */
        $this->client->withDockerStopResponse(output: '');

        /** @When the container is stopped */
        $stopped = $started->stop(gracePeriod: Duration::fromSeconds(seconds: 10));

        /** @Then the stop should be successful */
        self::assertTrue($stopped->isSuccessful());
    }

    public function testGetLogsWhenMySQLIsStartedThenReturnsWhatItWrote(): void
    {
        /** @Given a running MySQL container */
        $started = RunningMySQLContainer::startWith(client: $this->client, database: 'logs', hostname: 'logs-db');

        /** @And MySQL wrote a line */
        $this->client->withDockerLogsResponse(output: 'ready for connections');

        /** @When the logs are read */
        $logs = $started->getLogs();

        /** @Then they should carry that line */
        self::assertSame('ready for connections', $logs);
    }

    public function testRunWhenFilesAreRegisteredThenMySQLContainerStarts(): void
    {
        /** @Given a MySQL container with files to copy */
        $container = MySQLDockerContainer::from(image: 'mysql:8.1', client: $this->client)
            ->withName(name: 'copy-db')
            ->copyToContainer(pathOnHost: '/host/init', pathOnContainer: '/docker-entrypoint-initdb.d')
            ->withRootPassword(rootPassword: 'root');

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the container details */
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'copy-db',
                environment: ['MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @And the readiness check succeeds */
        $this->client->withDockerExecuteResponse(output: 'mysqld is alive');

        /** @When the container is started */
        $started = $container->run();

        /** @Then the container should be running with copy instructions executed */
        self::assertSame('copy-db', $started->getName());

        /** @And the docker cp command should have been executed */
        $commandLines = $this->client->getExecutedCommandLines();

        self::assertNotEmpty(
            array_filter(
                $commandLines,
                static fn(string $line): bool => str_contains($line, 'docker cp') && str_contains($line, '/host/init')
            )
        );
    }

    public function testRemoveWhenMySQLIsStartedThenDockerRemoveIsExecuted(): void
    {
        /** @Given a running MySQL container */
        $started = RunningMySQLContainer::startWith(
            client: $this->client,
            database: 'test_adm',
            hostname: 'remove-db',
            port: 3306
        );

        /** @When remove is called */
        $started->remove();

        /** @Then the docker rm command should have been executed */
        $commandLines = $this->client->getExecutedCommandLines();
        $removeCommand = $commandLines[5];

        self::assertStringContainsString('docker rm --force --volumes', $removeCommand);
    }

    public function testGetJdbcUrlWhenNoPortIsExposedThenDefaultsToPort3306(): void
    {
        /** @Given a running MySQL container with no exposed ports */
        $started = RunningMySQLContainer::startWith(
            client: $this->client,
            database: 'test_adm',
            hostname: 'test-db'
        );

        /** @When getting the JDBC URL */
        $jdbcUrl = $started->getJdbcUrl(options: []);

        /** @Then the URL should use the default MySQL port 3306 */
        self::assertSame('jdbc:mysql://test-db:3306/test_adm', $jdbcUrl);
    }

    public function testStopWhenGracePeriodIsGivenThenMySQLStopIsSuccessful(): void
    {
        /** @Given a running MySQL container */
        $started = RunningMySQLContainer::startWith(
            client: $this->client,
            database: 'test_adm',
            hostname: 'stop-timeout-db',
            port: 3306
        );

        /** @And the Docker stop command succeeds */
        $this->client->withDockerStopResponse(output: '');

        /** @When the container is stopped with a custom timeout */
        $stopped = $started->stop(gracePeriod: Duration::fromSeconds(seconds: 10));

        /** @Then the stop should be successful */
        self::assertTrue($stopped->isSuccessful());
    }

    public function testRunWhenCreateOptionIsAddedThenCreateCommandCarriesIt(): void
    {
        /** @Given a MySQL container with an option that has no method of its own */
        $container = MySQLDockerContainer::from(image: 'mysql:8.4', client: $this->client)
            ->withCreateOption(name: 'platform', value: 'linux/amd64');

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the container details */
        $this->client->withDockerInspectResponse(inspectResult: InspectResponseFixture::build());

        /** @When the container is started */
        $container->run();

        /** @Then the create command should carry the option */
        self::assertContains('--platform=linux/amd64', $this->client->getExecutedArguments()[0]);
    }

    public function testGetJdbcUrlWhenCustomOptionsAreGivenThenUrlCarriesThem(): void
    {
        /** @Given a running MySQL container */
        $started = RunningMySQLContainer::startWith(
            client: $this->client,
            database: 'test_adm',
            hostname: 'test-db',
            port: 3306
        );

        /** @When getting the JDBC URL with custom options */
        $jdbcUrl = $started->getJdbcUrl(options: ['connectTimeout' => '5000', 'useSSL' => 'true']);

        /** @Then the URL should include the custom options */
        self::assertSame(
            'jdbc:mysql://test-db:3306/test_adm?connectTimeout=5000&useSSL=true',
            $jdbcUrl
        );
    }

    public function testInspectionWhenMySQLIsStartedThenItFollowsTheContainer(): void
    {
        /** @Given a running MySQL container that exposes its port */
        $started = RunningMySQLContainer::startWith(
            client: $this->client,
            database: 'inspected',
            hostname: 'inspected-db',
            port: 3306
        );

        /** @And Docker reports the container running and healthy */
        $inspectResult = InspectResponseFixture::build(healthStatus: 'healthy');
        $this->client->withDockerInspectResponse(inspectResult: $inspectResult);
        $this->client->withDockerInspectResponse(inspectResult: $inspectResult);

        /** @When the container is inspected */
        $state = [
            $started->isHealthy(),
            $started->isRunning(),
            $started->getMappedPorts()->hostPortOf(portOnContainer: 3306)
        ];

        /** @Then the answers should be those of the container */
        self::assertSame([true, true, null], $state);
    }

    public function testRunIfNotExistsWhenContainerExistsThenStartedWasReused(): void
    {
        /** @Given a MySQL container that already exists */
        $container = MySQLDockerContainer::from(image: 'mysql:8.1', client: $this->client)
            ->withName(name: 'reused-db')
            ->withRootPassword(rootPassword: 'root');

        /** @And the Docker inspect returns the container details */
        $this->client->withDockerLookupResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'reused-db',
                environment: ['MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @When runIfNotExists is called */
        $started = $container->runIfNotExists();

        /** @Then the started container should report that it was reused */
        self::assertTrue($started->wasReused());
    }

    public function testRunWhenEphemeralStorageThenDataDirectoryIsATmpfsMount(): void
    {
        /** @Given a MySQL container with ephemeral storage */
        $container = MySQLDockerContainer::from(image: 'mysql:8.4', client: $this->client)
            ->withName(name: 'ephemeral-db')
            ->withRootPassword(rootPassword: 'root')
            ->withEphemeralStorage();

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the container details */
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'ephemeral-db',
                environment: ['MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @And the MySQL readiness check succeeds */
        $this->client->withDockerExecuteResponse(output: 'mysqld is alive');

        /** @When the MySQL container is started */
        $container->run();

        /** @Then the MySQL data directory should be a tmpfs mount */
        self::assertStringContainsString('--tmpfs /var/lib/mysql', $this->client->getExecutedCommandLines()[0]);
    }

    public function testRunWhenMySQLNeverBecomesReadyThenContainerWaitTimeout(): void
    {
        /** @Given a MySQL container with a very short readiness timeout */
        $container = MySQLDockerContainer::from(image: 'mysql:8.1', client: $this->client)
            ->withName(name: 'stuck-db')
            ->withDatabase(database: 'test_db')
            ->withRootPassword(rootPassword: 'root')
            ->withReadinessTimeout(timeout: Duration::fromSeconds(seconds: 1));

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the container details */
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'stuck-db',
                environment: ['MYSQL_DATABASE=test_db', 'MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @And the MySQL readiness check always fails */
        for ($index = 0; $index < 100; $index++) {
            $this->client->withDockerExecuteResponse(output: 'mysqld is not ready', isSuccessful: false);
        }

        /** @Then a ContainerWaitTimeout exception should be thrown */
        $this->expectException(ContainerWaitTimeout::class);
        $this->expectExceptionMessage('Container readiness check timed out after <1> seconds.');

        /** @When attempting to start the MySQL container */
        $container->run();
    }

    public function testRunWhenNoDatabaseIsConfiguredThenMySQLContainerStarts(): void
    {
        /** @Given a MySQL container without a database configured */
        $container = MySQLDockerContainer::from(image: 'mysql:8.1', client: $this->client)
            ->withName(name: 'no-db')
            ->withRootPassword(rootPassword: 'root');

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the container details */
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'no-db',
                environment: ['MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @And the MySQL readiness check succeeds */
        $this->client->withDockerExecuteResponse(output: 'mysqld is alive');

        /** @When the MySQL container is started (no CREATE DATABASE should be called) */
        $started = $container->run();

        /** @Then the container should start without errors */
        self::assertSame('no-db', $started->getName());
    }

    public function testRunWhenPasswordCarriesQuotesThenItIsEscapedInTheSetup(): void
    {
        /** @Given a MySQL container whose password and granted host carry quotes and backslashes */
        $container = MySQLDockerContainer::from(image: 'mysql:8.4', client: $this->client)
            ->withGrantedHosts(hosts: ["o'host"])
            ->withRootPassword(rootPassword: "p'a\\b");

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the root password */
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(environment: ["MYSQL_ROOT_PASSWORD=p'a\\b"])
        );

        /** @When the container is started */
        $container->run();

        /** @Then both literals should be escaped, while the password of the client stays as it is */
        $setup = array_last($this->client->getExecutedArguments());
        self::assertSame("MYSQL_PWD=p'a\\b", $setup[4]);
        self::assertSame(
            "CREATE USER IF NOT EXISTS 'root'@'o''host' IDENTIFIED BY 'p''a\\\\b'; "
            . "GRANT ALL PRIVILEGES ON *.* TO 'root'@'o''host' WITH GRANT OPTION; FLUSH PRIVILEGES;",
            $setup[8]
        );
    }

    public function testGetJdbcUrlWhenNoOptionsAreGivenThenUrlHasNoQueryString(): void
    {
        /** @Given a running MySQL container */
        $started = RunningMySQLContainer::startWith(
            client: $this->client,
            database: 'test_adm',
            hostname: 'test-db',
            port: 3306
        );

        /** @When getting the JDBC URL with empty options */
        $jdbcUrl = $started->getJdbcUrl(options: []);

        /** @Then the URL should not include any query string */
        self::assertSame('jdbc:mysql://test-db:3306/test_adm', $jdbcUrl);
    }

    public function testRunWhenMySQLNeverBecomesReadyThenTheContainerIsRemoved(): void
    {
        /** @Given a MySQL container with a readiness timeout of one second */
        $container = MySQLDockerContainer::from(image: 'mysql:8.4', client: $this->client)
            ->withName(name: 'never-ready')
            ->withRootPassword(rootPassword: 'root')
            ->withReadinessTimeout(timeout: Duration::fromSeconds(seconds: 1));

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the root password */
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'never-ready',
                environment: ['MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @And the MySQL readiness check always fails */
        for ($index = 0; $index < 10; $index++) {
            $this->client->withDockerExecuteResponse(output: 'mysqld is not ready', isSuccessful: false);
        }

        try {
            /** @When the container is started */
            $container->run();
        } catch (ContainerWaitTimeout) {
            /** @Then the container should be removed, since no one holds it */
            self::assertContains(
                sprintf('docker rm --force --volumes %s', InspectResponseFixture::shortContainerId()),
                $this->client->getExecutedCommandLines()
            );
        }
    }

    public function testRunWhenReadinessTimeoutIsGivenThenMySQLContainerStarts(): void
    {
        /** @Given a MySQL container with a custom readiness timeout */
        $container = MySQLDockerContainer::from(image: 'mysql:8.1', client: $this->client)
            ->withName(name: 'timeout-db')
            ->withDatabase(database: 'test_db')
            ->withRootPassword(rootPassword: 'root')
            ->withReadinessTimeout(timeout: Duration::fromSeconds(seconds: 60));

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the container details */
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'timeout-db',
                environment: ['MYSQL_DATABASE=test_db', 'MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @And the MySQL readiness check succeeds */
        $this->client->withDockerExecuteResponse(output: 'mysqld is alive');

        /** @And the database setup succeeds */
        $this->client->withDockerExecuteResponse(output: '');

        /** @When the MySQL container is started */
        $started = $container->run();

        /** @Then the container should start successfully */
        self::assertSame('timeout-db', $started->getName());
    }

    public function testGetLogsWhenMySQLContainerIsSharedThenReturnsWhatItWrote(): void
    {
        /** @Given a reused MySQL container */
        $started = SharedMySQLContainer::reusedWith(client: $this->client, database: 'logs', hostname: 'logs-db');

        /** @And MySQL wrote a line */
        $this->client->withDockerLogsResponse(output: 'ready for connections');

        /** @When the logs are read */
        $logs = $started->getLogs();

        /** @Then they should carry that line */
        self::assertSame('ready for connections', $logs);
    }

    public function testRunWhenEphemeralStorageThenServerStartsWithoutBinaryLog(): void
    {
        /** @Given a MySQL container with ephemeral storage */
        $container = MySQLDockerContainer::from(image: 'mysql:8.4', client: $this->client)
            ->withName(name: 'fast-db')
            ->withRootPassword(rootPassword: 'root')
            ->withEphemeralStorage();

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the container details */
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'fast-db',
                environment: ['MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @And the MySQL readiness check succeeds */
        $this->client->withDockerExecuteResponse(output: 'mysqld is alive');

        /** @When the MySQL container is started */
        $container->run();

        /** @Then the MySQL server should start without the binary log */
        self::assertSame(
            ['mysql:8.4', '--skip-log-bin'],
            array_slice($this->client->getExecutedArguments()[0], -2)
        );
    }

    public function testGetJdbcUrlWhenAnotherPortIsExposedThenUsesTheExposedPort(): void
    {
        /** @Given a running MySQL container with a non-default port */
        $started = RunningMySQLContainer::startWith(
            client: $this->client,
            database: 'test_adm',
            hostname: 'custom-port-db',
            port: 3307
        );

        /** @When getting the JDBC URL */
        $jdbcUrl = $started->getJdbcUrl(options: []);

        /** @Then the URL should use the exposed port 3307 instead of the default 3306 */
        self::assertSame('jdbc:mysql://custom-port-db:3307/test_adm', $jdbcUrl);
    }

    #[DataProvider('passwordsDataProvider')]
    public function testRunWhenDatabaseSetupFailsThenTheFailureCarriesNoPassword(string $password): void
    {
        /** @Given a MySQL container with granted hosts */
        $container = MySQLDockerContainer::from(image: 'mysql:8.4', client: $this->client)
            ->withGrantedHosts(hosts: ['%'])
            ->withRootPassword(rootPassword: $password);

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the root password */
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(
                environment: [sprintf('MYSQL_ROOT_PASSWORD=%s', $password)]
            )
        );

        /** @And the MySQL readiness check succeeds */
        $this->client->withDockerExecuteResponse(output: 'mysqld is alive');

        /** @And the database setup is rejected by MySQL */
        $this->client->withDockerExecuteResponse(output: 'ERROR 1396 (HY000)', isSuccessful: false);

        try {
            /** @When the container is started */
            $container->run();
        } catch (DockerCommandExecutionFailed $failure) {
            /** @Then the password should be masked in the environment and in the statement */
            $statement = "CREATE USER IF NOT EXISTS 'root'@'%' IDENTIFIED BY '***'; "
                . "GRANT ALL PRIVILEGES ON *.* TO 'root'@'%' WITH GRANT OPTION; FLUSH PRIVILEGES;";
            self::assertSame(
                sprintf(
                    "Failed to execute command <'env' 'MYSQL_PWD=***' 'mysql' '-uroot' '-e' %s> in Docker container. "
                    . 'Reason: ERROR 1396 (HY000)',
                    escapeshellarg($statement)
                ),
                $failure->getMessage()
            );
        }
    }

    public function testRunWhenMySQLBecomesReadyThenReturnsMySQLContainerStarted(): void
    {
        /** @Given a MySQL container with full configuration */
        $container = MySQLDockerContainer::from(image: 'mysql:8.1', client: $this->client)
            ->withName(name: 'test-db')
            ->withNetwork(name: 'my-net')
            ->withDatabase(database: 'test_adm')
            ->withPassword(password: 'secret')
            ->withTimezone(timezone: 'America/Sao_Paulo')
            ->withUsername(user: 'app_user')
            ->withPortMapping(portOnHost: 3306, portOnContainer: 3306)
            ->withGrantedHosts()
            ->withRootPassword(rootPassword: 'root')
            ->withoutAutoRemove()
            ->withVolumeMapping(pathOnHost: '/var/lib/mysql', pathOnContainer: '/var/lib/mysql');

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the container details */
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'test-db',
                environment: [
                    'TZ=America/Sao_Paulo',
                    'MYSQL_USER=app_user',
                    'MYSQL_PASSWORD=secret',
                    'MYSQL_DATABASE=test_adm',
                    'MYSQL_ROOT_PASSWORD=root'
                ],
                networkName: 'my-net',
                exposedPorts: ['3306/tcp' => (object)[]]
            )
        );

        /** @And the MySQL readiness check succeeds */
        $this->client->withDockerExecuteResponse(output: 'mysqld is alive');

        /** @And the database setup command succeeds */
        $this->client->withDockerExecuteResponse(output: '');

        /** @When the MySQL container is started */
        $started = $container->run();

        /** @Then it should return a MySQLContainerStarted instance */
        self::assertSame('test-db', $started->getName());
        self::assertSame(InspectResponseFixture::shortContainerId(), $started->getId());

        /** @And the environment variables should be accessible */
        self::assertSame(
            'test_adm',
            $started->getEnvironmentVariables()->getValueBy(
                key: 'MYSQL_DATABASE'
            )
        );
        self::assertSame(
            'app_user',
            $started->getEnvironmentVariables()->getValueBy(
                key: 'MYSQL_USER'
            )
        );
        self::assertSame(
            'secret',
            $started->getEnvironmentVariables()->getValueBy(
                key: 'MYSQL_PASSWORD'
            )
        );
        self::assertSame(
            'root',
            $started->getEnvironmentVariables()->getValueBy(
                key: 'MYSQL_ROOT_PASSWORD'
            )
        );

        /** @And the port should be exposed */
        self::assertSame(3306, $started->getAddress()->getPorts()->firstExposedPort());

        /** @And the docker run command should reflect delegated configuration */
        $commandLines = $this->client->getExecutedCommandLines();
        $runCommand = $commandLines[1];

        self::assertStringNotContainsString('--rm', $runCommand);
        self::assertStringContainsString('--volume /var/lib/mysql:/var/lib/mysql', $runCommand);
        self::assertStringContainsString('--publish 3306:3306', $runCommand);
        self::assertStringContainsString('TZ=America/Sao_Paulo', $runCommand);
        self::assertStringContainsString('MYSQL_USER=app_user', $runCommand);
        self::assertStringContainsString('MYSQL_PASSWORD=secret', $runCommand);
        self::assertStringContainsString('MYSQL_DATABASE=test_adm', $runCommand);
        self::assertStringContainsString('MYSQL_ROOT_PASSWORD=root', $runCommand);

        /** @And the readiness probe should execute env-prefixed mysqladmin ping via docker exec */
        $readinessCommand = $commandLines[4];

        self::assertStringContainsString(
            'docker exec test-db env MYSQL_PWD=root mysqladmin ping -h 127.0.0.1',
            $readinessCommand
        );

        /** @And the database setup should include CREATE DATABASE, GRANT, and FLUSH */
        $setupCommand = $commandLines[5];

        self::assertStringContainsString('CREATE DATABASE IF NOT EXISTS `test_adm`', $setupCommand);
        self::assertStringContainsString('GRANT ALL PRIVILEGES', $setupCommand);
        self::assertStringContainsString('FLUSH PRIVILEGES', $setupCommand);

        /** @And the GRANT statements should include both default hosts */
        self::assertStringContainsString("'root'@'%'", $setupCommand);
        self::assertStringContainsString("'root'@'172.%'", $setupCommand);
    }

    public function testWithGrantedHostsThenLeavesTheOriginalDefinitionUntouched(): void
    {
        /** @Given a MySQL container without granted hosts */
        $container = MySQLDockerContainer::from(image: 'mysql:8.4', client: $this->client)
            ->withName(name: 'plain-db')
            ->withRootPassword(rootPassword: 'root');

        /** @And a copy of it granting root access from any host */
        $container->withGrantedHosts();

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the MySQL settings */
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'plain-db',
                environment: ['MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @When the original definition runs */
        $container->run();

        /** @Then no grant should have been issued */
        self::assertStringNotContainsString('GRANT', implode(PHP_EOL, $this->client->getExecutedCommandLines()));
    }

    public function testRunWhenDatabaseSetupFailsThenDockerCommandExecutionFailed(): void
    {
        /** @Given a MySQL container with a database to create */
        $container = MySQLDockerContainer::from(image: 'mysql:8.4', client: $this->client)
            ->withName(name: 'setup-fails')
            ->withDatabase(database: 'test_db')
            ->withRootPassword(rootPassword: 'root');

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the database and the root password */
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'setup-fails',
                environment: ['MYSQL_DATABASE=test_db', 'MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @And the MySQL readiness check succeeds */
        $this->client->withDockerExecuteResponse(output: 'mysqld is alive');

        /** @And the database setup is rejected by MySQL */
        $this->client->withDockerExecuteResponse(output: 'ERROR 1064 (42000): syntax error', isSuccessful: false);

        /** @Then the failure should name the setup command and carry the error reported by MySQL */
        $this->expectException(DockerCommandExecutionFailed::class);
        $this->expectExceptionMessageMatches(
            "/<'env' 'MYSQL_PWD=\*{3}' 'mysql' '-uroot' '-e' "
            . "'CREATE DATABASE IF NOT EXISTS `test_db`; FLUSH PRIVILEGES;'>"
            . '.*Reason: ERROR 1064 \(42000\): syntax error$/'
        );

        /** @When the container is started */
        $container->run();
    }

    public function testRunWhenReadinessCheckAlwaysThrowsThenContainerWaitTimeout(): void
    {
        /** @Given a MySQL container with a very short readiness timeout */
        $container = MySQLDockerContainer::from(image: 'mysql:8.1', client: $this->client)
            ->withName(name: 'crash-db')
            ->withRootPassword(rootPassword: 'root')
            ->withReadinessTimeout(timeout: Duration::fromSeconds(seconds: 1));

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the container details */
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'crash-db',
                environment: ['MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @And the MySQL readiness check always throws exceptions */
        for ($index = 0; $index < 100; $index++) {
            $this->client->withDockerExecuteException(
                exception: DockerCommandExecutionFailed::from(reason: 'container crashed', command: 'docker exec')
            );
        }

        /** @Then a ContainerWaitTimeout exception should be thrown (not DockerCommandExecutionFailed) */
        $this->expectException(ContainerWaitTimeout::class);

        /** @When attempting to start the MySQL container */
        $container->run();
    }

    public function testGetAddressWhenMySQLIsStartedThenReturnsTheContainerAddress(): void
    {
        /** @Given a running MySQL container */
        $started = RunningMySQLContainer::startWith(
            client: $this->client,
            database: 'test_adm',
            hostname: 'address-db',
            port: 3306
        );

        /** @When getting the container address */
        $address = $started->getAddress();

        /** @Then the address should delegate correctly */
        self::assertSame('address-db', $address->getHostname());
        self::assertSame('172.22.0.2', $address->getIp());
        self::assertSame(3306, $address->getPorts()->firstExposedPort());
        self::assertSame([3306], $address->getPorts()->exposedPorts());
    }

    #[DataProvider('databasesDataProvider')]
    public function testGetJdbcUrlWhenReusedThenPointsToTheDatabaseOfTheDefinition(string $defined, string $url): void
    {
        /** @Given a MySQL container */
        $container = MySQLDockerContainer::from(image: 'mysql:8.4', client: $this->client)
            ->withName(name: 'shared-db')
            ->withEnvironmentVariable(key: 'MYSQL_DATABASE', value: $defined);

        /** @And the lookup finds a container started with the database "orders" */
        $this->client->withDockerLookupResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'shared-db',
                environment: ['MYSQL_DATABASE=orders', 'MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @When the JDBC URL of the reused container is read */
        $started = $container->runIfNotExists();

        /** @Then it should carry the database of the definition, or the one of the container when it names none */
        self::assertSame($url, $started->getJdbcUrl(options: []));

        /** @And the environment variables should stay the ones of the container */
        self::assertSame('orders', $started->getEnvironmentVariables()->getValueBy(key: 'MYSQL_DATABASE'));
    }

    public function testRunIfNotExistsWhenContainerIsNewThenWaitsUntilMySQLIsReady(): void
    {
        /** @Given a MySQL container that does not exist yet */
        $container = MySQLDockerContainer::from(image: 'mysql:8.4', client: $this->client)
            ->withName(name: 'booting-db')
            ->withDatabase(database: 'booting_db')
            ->withRootPassword(rootPassword: 'root');

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the MySQL settings */
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'booting-db',
                environment: ['MYSQL_DATABASE=booting_db', 'MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @And MySQL accepts connections only on the second ping */
        $this->client->withDockerExecuteResponse(output: 'mysqld is not ready', isSuccessful: false);

        /** @When runIfNotExists is called */
        $container->runIfNotExists();

        /** @Then MySQL should have been pinged until ready, and only then the database set up */
        self::assertSame(
            [
                'docker exec booting-db env MYSQL_PWD=root mysqladmin ping -h 127.0.0.1',
                'docker exec booting-db env MYSQL_PWD=root mysqladmin ping -h 127.0.0.1',
                implode(' ', [
                    'docker exec booting-db env MYSQL_PWD=root mysql -uroot -e',
                    'CREATE DATABASE IF NOT EXISTS `booting_db`; FLUSH PRIVILEGES;'
                ])
            ],
            array_values(
                array_filter(
                    $this->client->getExecutedCommandLines(),
                    static fn(string $commandLine): bool => str_starts_with($commandLine, 'docker exec')
                )
            )
        );
    }

    public function testRunWhenMySQLStopsAtStartupThenContainerStoppedUnexpectedly(): void
    {
        /** @Given a MySQL container without a root password */
        $container = MySQLDockerContainer::from(image: 'mysql:8.4', client: $this->client)->withName(name: 'dead-db');

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the container runs at first and then stops */
        $this->client->withDockerInspectResponse(inspectResult: InspectResponseFixture::build());
        $this->client->withDockerInspectResponse(inspectResult: InspectResponseFixture::build(status: 'exited'));

        /** @And the MySQL readiness check fails */
        $this->client->withDockerExecuteResponse(output: 'not running', isSuccessful: false);

        /** @And the logs tell why */
        $this->client->withDockerLogsResponse(output: 'password option is not specified');

        /** @Then the failure should carry the last log lines */
        $this->expectException(ContainerStoppedUnexpectedly::class);
        $this->expectExceptionMessage(
            'Container <dead-db> stopped before it was ready. Last log lines: <password option is not specified>.'
        );

        /** @When the container is started */
        $container->run();
    }

    public function testRunWhenNoGrantedHostsAreConfiguredThenMySQLContainerStarts(): void
    {
        /** @Given a MySQL container without granted hosts */
        $container = MySQLDockerContainer::from(image: 'mysql:8.1', client: $this->client)
            ->withName(name: 'no-grants')
            ->withDatabase(database: 'test_db')
            ->withRootPassword(rootPassword: 'root');

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the container details */
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'no-grants',
                environment: ['MYSQL_DATABASE=test_db', 'MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @And the MySQL readiness check succeeds */
        $this->client->withDockerExecuteResponse(output: 'mysqld is alive');

        /** @And the database setup succeeds */
        $this->client->withDockerExecuteResponse(output: '');

        /** @When the MySQL container is started (no GRANT PRIVILEGES should be called) */
        $started = $container->run();

        /** @Then the container should start without errors */
        self::assertSame('no-grants', $started->getName());

        /** @And the setup should include CREATE DATABASE but no GRANT statements */
        $commandLines = $this->client->getExecutedCommandLines();
        $setupCommand = $commandLines[4];

        self::assertStringContainsString('CREATE DATABASE IF NOT EXISTS `test_db`', $setupCommand);
        self::assertStringNotContainsString('GRANT ALL PRIVILEGES', $setupCommand);
    }

    public function testRunWhenReadinessTimeoutIsNotGivenThenWaitsUpToSixtySeconds(): void
    {
        /** @Given a MySQL container with the default readiness timeout */
        $container = MySQLDockerContainer::from(image: 'mysql:8.4', client: $this->client)
            ->withName(name: 'default-readiness')
            ->withRootPassword(rootPassword: 'root');

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the root password */
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'default-readiness',
                environment: ['MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @And the MySQL readiness check always fails */
        for ($index = 0; $index < 300; $index++) {
            $this->client->withDockerExecuteResponse(output: 'mysqld is not ready', isSuccessful: false);
        }

        /** @Then a timeout exception carrying the default sixty seconds should be thrown */
        $this->expectException(ContainerWaitTimeout::class);
        $this->expectExceptionMessage('Container readiness check timed out after <60> seconds.');

        /** @When the container is started */
        $container->run();
    }

    public function testRunWhenTimezoneNamesAreLeftOutThenTheImageIsToldToSkipThem(): void
    {
        /** @Given a MySQL container without the names of the time zones */
        $container = MySQLDockerContainer::from(image: 'mysql:8.4', client: $this->client)->withoutTimezoneNames();

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the container details */
        $this->client->withDockerInspectResponse(inspectResult: InspectResponseFixture::build());

        /** @When the container is started */
        $container->run();

        /** @Then the create command should carry the setting of the image */
        self::assertContains('MYSQL_INITDB_SKIP_TZINFO=1', $this->client->getExecutedArguments()[0]);
    }

    public function testWithCommandTimeoutThenBoundsTheCommandsOfTheMySQLContainer(): void
    {
        /** @Given a MySQL container with a command timeout of ten minutes */
        $container = MySQLDockerContainer::from(image: 'mysql:8.4', client: $this->client)
            ->withCommandTimeout(timeout: Duration::fromSeconds(seconds: 600));

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the container details */
        $this->client->withDockerInspectResponse(inspectResult: InspectResponseFixture::build());

        /** @When the container is started */
        $container->run();

        /** @Then the start and the inspection should carry that timeout, and the readiness check the shorter time of its wait */
        self::assertSame([300, 600, 600, 60], $this->client->getRequestedTimeouts());
    }

    public function testGetJdbcUrlWhenMySQLContainerIsSharedThenPointsToItsDatabase(): void
    {
        /** @Given a MySQL container reused from another process */
        $started = SharedMySQLContainer::reusedWith(
            client: $this->client,
            database: 'shared_adm',
            hostname: 'shared-db'
        );

        /** @When getting the JDBC URL */
        $jdbcUrl = $started->getJdbcUrl(options: []);

        /** @Then the URL should point to the database of the shared container */
        self::assertSame('jdbc:mysql://shared-db:3306/shared_adm', $jdbcUrl);
    }

    public function testRunWhenPullTimeoutIsGivenThenContainerCreationIsBoundedByIt(): void
    {
        /** @Given a MySQL container whose image may take up to ten minutes to pull */
        $container = MySQLDockerContainer::from(image: 'mysql:8.4', client: $this->client)
            ->withName(name: 'slow-pull-db')
            ->withPullTimeout(timeout: Duration::fromSeconds(seconds: 600))
            ->withRootPassword(rootPassword: 'root');

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the root password */
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'slow-pull-db',
                environment: ['MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @And the MySQL readiness check succeeds */
        $this->client->withDockerExecuteResponse(output: 'mysqld is alive');

        /** @When the container is started */
        $container->run();

        /** @Then the creation should be bounded by the given pull timeout, and the readiness check by the time of its wait */
        self::assertSame([600, 60], $this->client->getRequestedTimeouts());
    }

    public function testRunWhenDatabaseNameCarriesABacktickThenItIsEscapedInTheSetup(): void
    {
        /** @Given a MySQL container whose database name carries a hyphen and a backtick */
        $container = MySQLDockerContainer::from(image: 'mysql:8.4', client: $this->client)
            ->withName(name: 'quoted-db')
            ->withDatabase(database: 'my-data`base')
            ->withRootPassword(rootPassword: 'root');

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the database and the root password */
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'quoted-db',
                environment: ['MYSQL_DATABASE=my-data`base', 'MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @And the MySQL readiness check succeeds */
        $this->client->withDockerExecuteResponse(output: 'mysqld is alive');

        /** @When the container is started */
        $container->run();

        /** @Then the database name should be quoted as an identifier, with its backtick doubled */
        self::assertSame(
            'docker exec quoted-db env MYSQL_PWD=root mysql -uroot -e '
            . 'CREATE DATABASE IF NOT EXISTS `my-data``base`; FLUSH PRIVILEGES;',
            array_last($this->client->getExecutedCommandLines())
        );
    }

    public function testRunWhenEnvironmentVariableIsGivenThenMySQLContainerExposesIt(): void
    {
        /** @Given a MySQL container with a custom environment variable */
        $container = MySQLDockerContainer::from(image: 'mysql:8.1', client: $this->client)
            ->withName(name: 'env-db')
            ->withRootPassword(rootPassword: 'root')
            ->withEnvironmentVariable(key: 'CUSTOM_KEY', value: 'custom_value');

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the container details */
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'env-db',
                environment: ['MYSQL_ROOT_PASSWORD=root', 'CUSTOM_KEY=custom_value']
            )
        );

        /** @And the MySQL readiness check succeeds */
        $this->client->withDockerExecuteResponse(output: 'mysqld is alive');

        /** @When the MySQL container is started */
        $started = $container->run();

        /** @Then the custom environment variable should be accessible */
        self::assertSame(
            'custom_value',
            $started->getEnvironmentVariables()->getValueBy(
                key: 'CUSTOM_KEY'
            )
        );

        /** @And the docker run command should include the custom environment variable */
        $runCommand = $this->client->getExecutedCommandLines()[0];

        self::assertStringContainsString('CUSTOM_KEY=custom_value', $runCommand);
    }

    public function testExecuteAfterStartedWhenMySQLContainerIsSharedThenRunsInsideIt(): void
    {
        /** @Given a MySQL container reused from another process */
        $started = SharedMySQLContainer::reusedWith(
            client: $this->client,
            database: 'shared_adm',
            hostname: 'shared-db'
        );

        /** @And the Docker daemon answers the next command */
        $this->client->withDockerExecuteResponse(output: 'shared_adm');

        /** @When a command runs inside the shared container */
        $execution = $started->executeAfterStarted(commands: ['mysql', '-e', 'SHOW DATABASES;']);

        /** @Then the command output should be returned */
        self::assertSame('shared_adm', $execution->getOutput());
    }

    public function testInspectionWhenMySQLContainerIsSharedThenItFollowsTheContainer(): void
    {
        /** @Given a reused MySQL container */
        $started = SharedMySQLContainer::reusedWith(
            client: $this->client,
            database: 'inspected',
            hostname: 'inspected-db'
        );

        /** @And Docker reports the container running and healthy */
        $inspectResult = InspectResponseFixture::build(healthStatus: 'healthy');
        $this->client->withDockerInspectResponse(inspectResult: $inspectResult);
        $this->client->withDockerInspectResponse(inspectResult: $inspectResult);

        /** @When the container is inspected */
        $state = [
            $started->isHealthy(),
            $started->isRunning(),
            $started->getMappedPorts()->hostPortOf(portOnContainer: 3306)
        ];

        /** @Then the answers should be those of the container */
        self::assertSame([true, true, null], $state);
    }

    public function testRunIfNotExistsWhenContainerIsReusedThenWaitsUntilMySQLIsReady(): void
    {
        /** @Given a MySQL container another process has just started */
        $container = MySQLDockerContainer::from(image: 'mysql:8.4', client: $this->client)
            ->withName(name: 'shared-db')
            ->withRootPassword(rootPassword: 'root');

        /** @And the inspect response carries the MySQL settings */
        $this->client->withDockerLookupResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'shared-db',
                environment: ['MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @And MySQL accepts connections only on the second ping */
        $this->client->withDockerExecuteResponse(output: 'mysqld is not ready', isSuccessful: false);

        /** @When runIfNotExists is called */
        $container->runIfNotExists();

        /** @Then MySQL should have been pinged until it accepted connections */
        self::assertSame(
            2,
            count(
                array_filter(
                    $this->client->getExecutedCommandLines(),
                    static fn(string $commandLine): bool => str_contains($commandLine, 'mysqladmin ping')
                )
            )
        );
    }

    public function testRunIfNotExistsWhenMySQLContainerIsMissingThenANewOneIsStarted(): void
    {
        /** @Given a MySQL container that does not exist */
        $container = MySQLDockerContainer::from(image: 'mysql:8.1', client: $this->client)
            ->withName(name: 'new-db')
            ->withDatabase(database: 'new_db')
            ->withRootPassword(rootPassword: 'root');

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the container details */
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'new-db',
                environment: ['MYSQL_DATABASE=new_db', 'MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @And the MySQL readiness check succeeds */
        $this->client->withDockerExecuteResponse(output: 'mysqld is alive');

        /** @And the database setup succeeds */
        $this->client->withDockerExecuteResponse(output: '');

        /** @When runIfNotExists is called */
        $started = $container->runIfNotExists();

        /** @Then a new container should be created */
        self::assertSame('new-db', $started->getName());
    }

    public function testRunWhenASingleGrantedHostIsConfiguredThenMySQLContainerStarts(): void
    {
        /** @Given a MySQL container with a single granted host */
        $container = MySQLDockerContainer::from(image: 'mysql:8.1', client: $this->client)
            ->withName(name: 'single-grant')
            ->withDatabase(database: 'test_db')
            ->withGrantedHosts(hosts: ['%'])
            ->withRootPassword(rootPassword: 'root');

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the container details */
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'single-grant',
                environment: ['MYSQL_DATABASE=test_db', 'MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @And the MySQL readiness check succeeds */
        $this->client->withDockerExecuteResponse(output: 'mysqld is alive');

        /** @And the database setup succeeds */
        $this->client->withDockerExecuteResponse(output: '');

        /** @When the container is started */
        $started = $container->run();

        /** @Then the container should start successfully */
        self::assertSame('single-grant', $started->getName());
    }

    public function testRunWhenDatabaseSetupAndCleanUpFailThenTheSetupFailureIsRaised(): void
    {
        /** @Given a MySQL container with a database */
        $container = MySQLDockerContainer::from(image: 'mysql:8.4', client: $this->client)
            ->withDatabase(database: 'test_adm');

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the database */
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(environment: ['MYSQL_DATABASE=test_adm'])
        );

        /** @And the MySQL readiness check succeeds */
        $this->client->withDockerExecuteResponse(output: 'mysqld is alive');

        /** @And the database setup is rejected by MySQL */
        $this->client->withDockerExecuteResponse(output: 'ERROR 1044 (42000)', isSuccessful: false);

        /** @And Docker refuses to remove the container */
        $this->client->withDockerRemoveResponse(output: 'device or resource busy', isSuccessful: false);

        /** @Then the reason of MySQL should be raised */
        $this->expectException(DockerCommandExecutionFailed::class);
        $this->expectExceptionMessageMatches('/Reason: ERROR 1044 \(42000\)$/');

        /** @When the container is started */
        $container->run();
    }

    public function testStopWhenMySQLContainerIsSharedThenStopsTheUnderlyingContainer(): void
    {
        /** @Given a MySQL container reused from another process */
        $started = SharedMySQLContainer::reusedWith(
            client: $this->client,
            database: 'shared_adm',
            hostname: 'shared-db'
        );

        /** @When the shared container is stopped */
        $started->stop(gracePeriod: Duration::fromSeconds(seconds: 5));

        /** @Then a docker stop command should target the existing container */
        self::assertContains(
            sprintf('docker stop -t 5 %s', InspectResponseFixture::shortContainerId()),
            $this->client->getExecutedCommandLines()
        );
    }

    public function testGetJdbcUrlWhenOptionsAreOmittedThenUrlCarriesTheDefaultOptions(): void
    {
        /** @Given a running MySQL container */
        $started = RunningMySQLContainer::startWith(
            client: $this->client,
            database: 'test_adm',
            hostname: 'test-db',
            port: 3306
        );

        /** @When getting the JDBC URL with default options */
        $jdbcUrl = $started->getJdbcUrl();

        /** @Then the URL should include default JDBC options */
        $options = implode('&', [
            'useSSL=false',
            'useUnicode=yes',
            'characterEncoding=UTF-8',
            'allowPublicKeyRetrieval=true'
        ]);
        $template = 'jdbc:mysql://test-db:3306/test_adm?%s';

        self::assertSame(sprintf($template, $options), $jdbcUrl);
    }

    public function testRunWhenGrantedHostsAndEphemeralStorageThenGrantsAreStillApplied(): void
    {
        /** @Given a MySQL container with granted hosts, then ephemeral storage */
        $container = MySQLDockerContainer::from(image: 'mysql:8.4', client: $this->client)
            ->withName(name: 'grants-kept-db')
            ->withGrantedHosts(hosts: ['10.%'])
            ->withRootPassword(rootPassword: 'root')
            ->withEphemeralStorage();

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the container details */
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'grants-kept-db',
                environment: ['MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @And the MySQL readiness check succeeds */
        $this->client->withDockerExecuteResponse(output: 'mysqld is alive');

        /** @When the MySQL container is started */
        $container->run();

        /** @Then the granted host should still be created */
        self::assertStringContainsString(
            "CREATE USER IF NOT EXISTS 'root'@'10.%'",
            array_last($this->client->getExecutedCommandLines())
        );
    }

    public function testExecuteAfterStartedWhenMySQLIsStartedThenReturnsTheCommandOutput(): void
    {
        /** @Given a running MySQL container */
        $started = RunningMySQLContainer::startWith(
            client: $this->client,
            database: 'test_adm',
            hostname: 'exec-db',
            port: 3306
        );

        /** @And a command execution returns output */
        $this->client->withDockerExecuteResponse(output: 'SHOW DATABASES output');

        /** @When commands are executed inside the container */
        $execution = $started->executeAfterStarted(commands: ['mysql', '-e', 'SHOW DATABASES']);

        /** @Then the execution should return the output */
        self::assertTrue($execution->isSuccessful());
        self::assertSame('SHOW DATABASES output', $execution->getOutput());
    }

    public function testRunIfNotExistsWhenMySQLNeverBecomesReadyThenContainerWaitTimeout(): void
    {
        /** @Given a MySQL container with a readiness timeout of one second */
        $container = MySQLDockerContainer::from(image: 'mysql:8.4', client: $this->client)
            ->withName(name: 'never-db')
            ->withRootPassword(rootPassword: 'root')
            ->withReadinessTimeout(timeout: Duration::fromSeconds(seconds: 1));

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the MySQL settings */
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'never-db',
                environment: ['MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @And MySQL never accepts connections */
        for ($index = 0; $index < 10; $index++) {
            $this->client->withDockerExecuteResponse(output: 'mysqld is not ready', isSuccessful: false);
        }

        /** @Then a timeout exception carrying the readiness timeout should be thrown */
        $this->expectException(ContainerWaitTimeout::class);
        $this->expectExceptionMessage('Container readiness check timed out after <1> seconds.');

        /** @When runIfNotExists is called */
        $container->runIfNotExists();
    }

    public function testStopOnShutdownWhenMySQLIsStartedThenRegistersOneShutdownCallback(): void
    {
        /** @Given shutdown callbacks are captured instead of being registered */
        HostMock::captureShutdown();

        /** @And a Docker client */
        $client = new ClientMock();

        /** @And a MySQL container */
        $container = MySQLDockerContainer::from(image: 'mysql:8.1', client: $client)
            ->withName(name: 'shutdown-db')
            ->withDatabase(database: 'test_adm')
            ->withRootPassword(rootPassword: 'root');

        /** @And the Docker daemon creates the container */
        $client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the MySQL settings */
        $client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'shutdown-db',
                environment: ['MYSQL_DATABASE=test_adm', 'MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @And the container is started */
        $started = $container->run();

        /** @When stopOnShutdown is called */
        $started->stopOnShutdown();

        /** @Then exactly one shutdown callback should have been registered */
        self::assertSame(1, HostMock::shutdownCallbackCount());
    }

    #[DataProvider('incompleteUsersDataProvider')]
    public function testRunIfNotExistsWhenTheUserIsIncompleteThenOnlyTheDatabaseIsCreated(string $key): void
    {
        /** @Given a MySQL container with a database and half of a user */
        $container = MySQLDockerContainer::from(image: 'mysql:8.4', client: $this->client)
            ->withName(name: 'shared-db')
            ->withDatabase(database: 'billing')
            ->withEnvironmentVariable(key: $key, value: 'app');

        /** @And the lookup finds a container started with another database */
        $this->client->withDockerLookupResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'shared-db',
                environment: ['MYSQL_DATABASE=orders', 'MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @When runIfNotExists is called */
        $container->runIfNotExists();

        /** @Then no user should be created */
        self::assertSame(
            'CREATE DATABASE IF NOT EXISTS `billing`; FLUSH PRIVILEGES;',
            array_last((array)array_last($this->client->getExecutedArguments()))
        );
    }

    public function testRunWhenReadinessCheckFailsAtFirstThenItIsRetriedUntilMySQLIsReady(): void
    {
        /** @Given a MySQL container */
        $container = MySQLDockerContainer::from(image: 'mysql:8.1', client: $this->client)
            ->withName(name: 'retry-db')
            ->withDatabase(database: 'test_db')
            ->withRootPassword(rootPassword: 'root')
            ->withReadinessTimeout(timeout: Duration::fromSeconds(seconds: 10));

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the container details */
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'retry-db',
                environment: ['MYSQL_DATABASE=test_db', 'MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @And the MySQL readiness check fails, for the first time */
        $this->client->withDockerExecuteResponse(output: 'not ready', isSuccessful: false);

        /** @And the MySQL readiness check fails, for the second time */
        $this->client->withDockerExecuteResponse(output: 'not ready', isSuccessful: false);

        /** @And the MySQL readiness check succeeds */
        $this->client->withDockerExecuteResponse(output: 'mysqld is alive');

        /** @And the CREATE DATABASE command succeeds */
        $this->client->withDockerExecuteResponse(output: '');

        /** @When the MySQL container is started */
        $started = $container->run();

        /** @Then the container should start after retries */
        self::assertSame('retry-db', $started->getName());
    }

    public function testRunIfNotExistsWhenContainerIsReusedThenOneCommandCompletesTheSetup(): void
    {
        /** @Given a MySQL container that another process has started */
        $container = MySQLDockerContainer::from(image: 'mysql:8.4', client: $this->client)
            ->withName(name: 'shared-db')
            ->withDatabase(database: 'orders')
            ->withPassword(password: 'secret')
            ->withUsername(user: 'app')
            ->withRootPassword(rootPassword: 'root');

        /** @And the lookup finds it with the same database */
        $this->client->withDockerLookupResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'shared-db',
                environment: ['MYSQL_DATABASE=orders', 'MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @When runIfNotExists is called */
        $container->runIfNotExists();

        /** @Then the setup over the network should be the only command that runs inside it */
        self::assertSame(
            [
                implode(' ', [
                    'docker exec shared-db env MYSQL_PWD=root mysql -uroot -h 127.0.0.1 -e',
                    'CREATE DATABASE IF NOT EXISTS `orders`; FLUSH PRIVILEGES;'
                ])
            ],
            array_slice($this->client->getExecutedCommandLines(), 1)
        );
    }

    public function testRunIfNotExistsWhenEphemeralStorageThenServerStartsWithoutBinaryLog(): void
    {
        /** @Given a MySQL container with ephemeral storage that does not exist yet */
        $container = MySQLDockerContainer::from(image: 'mysql:8.4', client: $this->client)
            ->withName(name: 'shared-fast-db')
            ->withRootPassword(rootPassword: 'root')
            ->withEphemeralStorage();

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the container details */
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'shared-fast-db',
                environment: ['MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @And the MySQL readiness check succeeds */
        $this->client->withDockerExecuteResponse(output: 'mysqld is alive');

        /** @When runIfNotExists is called */
        $container->runIfNotExists();

        /** @Then the MySQL server should start without the binary log */
        self::assertSame(
            ['mysql:8.4', '--skip-log-bin'],
            array_slice($this->client->getExecutedArguments()[1], -2)
        );
    }

    public function testRunWhenReadinessCheckThrowsAtFirstThenItIsRetriedUntilMySQLIsReady(): void
    {
        /** @Given a MySQL container */
        $container = MySQLDockerContainer::from(image: 'mysql:8.1', client: $this->client)
            ->withName(name: 'exception-db')
            ->withDatabase(database: 'test_db')
            ->withRootPassword(rootPassword: 'root')
            ->withReadinessTimeout(timeout: Duration::fromSeconds(seconds: 10));

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the container details */
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'exception-db',
                environment: ['MYSQL_DATABASE=test_db', 'MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @And the MySQL readiness check throws */
        $this->client->withDockerExecuteException(
            exception: DockerCommandExecutionFailed::from(reason: 'container not running', command: 'docker exec')
        );

        /** @And the MySQL readiness check succeeds */
        $this->client->withDockerExecuteResponse(output: 'mysqld is alive');

        /** @And the CREATE DATABASE command succeeds */
        $this->client->withDockerExecuteResponse(output: '');

        /** @When the MySQL container is started */
        $started = $container->run();

        /** @Then the container should start after the exception was caught and retried */
        self::assertSame('exception-db', $started->getName());
    }

    public function testRunWhenWaitBeforeRunIsRegisteredThenItIsEvaluatedBeforeMySQLStarts(): void
    {
        /** @Given a MySQL container with a wait-before-run condition */
        $condition = $this->createMock(ContainerReady::class);

        /** @And the condition holds on its only check */
        $condition->expects(self::once())->method('isReady')->willReturn(true);

        /** @And the container is configured */
        $container = MySQLDockerContainer::from(image: 'mysql:8.1', client: $this->client)
            ->withName(name: 'wait-db')
            ->withRootPassword(rootPassword: 'root')
            ->withWaitBeforeRun(
                wait: ContainerWaitForDependency::untilReady(condition: $condition)
            );

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the container details */
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'wait-db',
                environment: ['MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @And the MySQL readiness check succeeds */
        $this->client->withDockerExecuteResponse(output: 'mysqld is alive');

        /** @When the container is started */
        $started = $container->run();

        /** @Then the wait-before-run condition should have been evaluated */
        self::assertSame('wait-db', $started->getName());
    }

    public function testRunWhenEphemeralStorageAndGrantedHostsThenServerStillSkipsBinaryLog(): void
    {
        /** @Given a MySQL container with ephemeral storage */
        $ephemeral = MySQLDockerContainer::from(image: 'mysql:8.4', client: $this->client)
            ->withName(name: 'granted-fast-db')
            ->withRootPassword(rootPassword: 'root')
            ->withEphemeralStorage();

        /** @And granted hosts and a readiness timeout applied after the ephemeral storage */
        $container = $ephemeral
            ->withGrantedHosts(hosts: ['%'])
            ->withReadinessTimeout(timeout: Duration::fromSeconds(seconds: 5));

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the container details */
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'granted-fast-db',
                environment: ['MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @And the MySQL readiness check and the grant statements succeed */
        $this->client->withDockerExecuteResponse(output: 'mysqld is alive');

        /** @When the MySQL container is started */
        $container->run();

        /** @Then the MySQL server should still start without the binary log */
        self::assertSame(
            ['mysql:8.4', '--skip-log-bin'],
            array_slice($this->client->getExecutedArguments()[0], -2)
        );
    }

    public function testRunWhenReadinessTimeoutAndEphemeralStorageThenTimeoutIsStillApplied(): void
    {
        /** @Given a MySQL container with a short readiness timeout */
        $timed = MySQLDockerContainer::from(image: 'mysql:8.4', client: $this->client)
            ->withName(name: 'timeout-kept-db')
            ->withRootPassword(rootPassword: 'root')
            ->withReadinessTimeout(timeout: Duration::fromSeconds(seconds: 1));

        /** @And ephemeral storage applied after the readiness timeout */
        $container = $timed->withEphemeralStorage();

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the container details */
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'timeout-kept-db',
                environment: ['MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @And the MySQL readiness check always fails */
        for ($index = 0; $index < 4; $index++) {
            $this->client->withDockerExecuteResponse(output: 'mysqld is not ready', isSuccessful: false);
        }

        /** @Then a ContainerWaitTimeout exception should be thrown after the short timeout */
        $this->expectException(ContainerWaitTimeout::class);
        $this->expectExceptionMessage('Container readiness check timed out after <1> seconds.');

        /** @When the MySQL container is started */
        $container->run();
    }

    public function testRunIfNotExistsWhenMySQLNeverBecomesReadyThenTheSharedContainerIsKept(): void
    {
        /** @Given a shared MySQL container with a readiness timeout of one second */
        $container = MySQLDockerContainer::from(image: 'mysql:8.4', client: $this->client)
            ->withName(name: 'shared-never-ready')
            ->withRootPassword(rootPassword: 'root')
            ->withReadinessTimeout(timeout: Duration::fromSeconds(seconds: 1));

        /** @And the lookup finds the container another process started */
        $this->client->withDockerLookupResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'shared-never-ready',
                environment: ['MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @And the MySQL readiness check always fails */
        for ($index = 0; $index < 10; $index++) {
            $this->client->withDockerExecuteResponse(output: 'mysqld is not ready', isSuccessful: false);
        }

        try {
            /** @When the container is asked for */
            $container->runIfNotExists();
        } catch (ContainerWaitTimeout) {
            /** @Then the shared container should not be removed */
            self::assertNotContains(
                sprintf('docker rm --force --volumes %s', InspectResponseFixture::shortContainerId()),
                $this->client->getExecutedCommandLines()
            );
        }
    }

    public function testRunIfNotExistsWhenReusedWithAnotherDatabaseThenItIsCreatedForItsUser(): void
    {
        /** @Given a MySQL container whose names need escaping */
        $container = MySQLDockerContainer::from(image: 'mysql:8.4', client: $this->client)
            ->withName(name: 'shared-db')
            ->withDatabase(database: 'bill_`ing')
            ->withPassword(password: "se'cret")
            ->withUsername(user: "o'app")
            ->withGrantedHosts(hosts: ['%'])
            ->withRootPassword(rootPassword: 'ignored');

        /** @And the lookup finds a container started with another database and another root password */
        $this->client->withDockerLookupResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'shared-db',
                environment: ['MYSQL_DATABASE=orders', 'MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @When runIfNotExists is called */
        $container->runIfNotExists();

        /** @Then its own database should be created, and its own user should receive access to it */
        self::assertSame(
            [
                'docker',
                'exec',
                'shared-db',
                'env',
                'MYSQL_PWD=root',
                'mysql',
                '-uroot',
                '-h',
                '127.0.0.1',
                '-e',
                implode(' ', [
                    'CREATE DATABASE IF NOT EXISTS `bill_``ing`;',
                    "CREATE USER IF NOT EXISTS 'o''app'@'%' IDENTIFIED BY 'se''cret';",
                    "GRANT ALL ON `bill\_``ing`.* TO 'o''app'@'%';",
                    "CREATE USER IF NOT EXISTS 'root'@'%' IDENTIFIED BY 'root';",
                    "GRANT ALL PRIVILEGES ON *.* TO 'root'@'%' WITH GRANT OPTION;",
                    'FLUSH PRIVILEGES;'
                ])
            ],
            array_last($this->client->getExecutedArguments())
        );
    }

    public function testRunIfNotExistsWhenTheDatabaseHasWildcardsThenAccessIsGrantedToItAlone(): void
    {
        /** @Given a MySQL container whose database is named with the wildcards of a grant */
        $container = MySQLDockerContainer::from(image: 'mysql:8.4', client: $this->client)
            ->withName(name: 'shared-db')
            ->withDatabase(database: 'a%b_c')
            ->withPassword(password: 'secret')
            ->withUsername(user: 'app');

        /** @And the lookup finds a container started with another database */
        $this->client->withDockerLookupResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'shared-db',
                environment: ['MYSQL_DATABASE=orders', 'MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @When runIfNotExists is called */
        $container->runIfNotExists();

        /** @Then the wildcards should be escaped in the grant and nowhere else */
        self::assertSame(
            implode(' ', [
                'CREATE DATABASE IF NOT EXISTS `a%b_c`;',
                "CREATE USER IF NOT EXISTS 'app'@'%' IDENTIFIED BY 'secret';",
                "GRANT ALL ON `a\%b\_c`.* TO 'app'@'%';",
                'FLUSH PRIVILEGES;'
            ]),
            array_last((array)array_last($this->client->getExecutedArguments()))
        );
    }

    public function testRunIfNotExistsWhenTheNetworkRefusesTheSetupThenItRunsOnceMySQLIsReady(): void
    {
        /** @Given a MySQL container that another process has just started */
        $container = MySQLDockerContainer::from(image: 'mysql:8.4', client: $this->client)
            ->withName(name: 'shared-db')
            ->withDatabase(database: 'orders')
            ->withRootPassword(rootPassword: 'root');

        /** @And the lookup finds it */
        $this->client->withDockerLookupResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'shared-db',
                environment: ['MYSQL_DATABASE=orders', 'MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @And MySQL does not accept connections over the network yet */
        $this->client->withDockerExecuteResponse(output: "Can't connect to MySQL server", isSuccessful: false);

        /** @When runIfNotExists is called */
        $container->runIfNotExists();

        /** @Then MySQL should be pinged, and then set up through its socket */
        self::assertSame(
            [
                'docker exec shared-db env MYSQL_PWD=root mysqladmin ping -h 127.0.0.1',
                implode(' ', [
                    'docker exec shared-db env MYSQL_PWD=root mysql -uroot -e',
                    'CREATE DATABASE IF NOT EXISTS `orders`; FLUSH PRIVILEGES;'
                ])
            ],
            array_slice($this->client->getExecutedCommandLines(), 2)
        );
    }

    public function testRunWhenEphemeralStorageAndCommandsThenServerArgumentsFollowTheCommands(): void
    {
        /** @Given a MySQL container with ephemeral storage */
        $container = MySQLDockerContainer::from(image: 'mysql:8.4', client: $this->client)
            ->withName(name: 'command-db')
            ->withRootPassword(rootPassword: 'root')
            ->withEphemeralStorage();

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the container details */
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'command-db',
                environment: ['MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @And the MySQL readiness check succeeds */
        $this->client->withDockerExecuteResponse(output: 'mysqld is alive');

        /** @When the MySQL container is started with an explicit server command */
        $container->run(commands: ['mysqld', '--character-set-server=utf8mb4']);

        /** @Then the explicit command should come first and the ephemeral server arguments after it */
        self::assertSame(
            ['mysql:8.4', 'mysqld', '--character-set-server=utf8mb4', '--skip-log-bin'],
            array_slice($this->client->getExecutedArguments()[0], -4)
        );
    }

    public function testRunIfNotExistsWhenTheSetupOverTheNetworkIsInterruptedThenMySQLIsAwaited(): void
    {
        /** @Given a MySQL container that another process has just started */
        $container = MySQLDockerContainer::from(image: 'mysql:8.4', client: $this->client)
            ->withName(name: 'shared-db')
            ->withDatabase(database: 'orders')
            ->withRootPassword(rootPassword: 'root');

        /** @And the lookup finds it */
        $this->client->withDockerLookupResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'shared-db',
                environment: ['MYSQL_DATABASE=orders', 'MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @And the first command inside it cannot run */
        $this->client->withDockerExecuteException(
            exception: DockerCommandExecutionFailed::from(reason: 'timed out', command: 'docker exec')
        );

        /** @When runIfNotExists is called */
        $started = $container->runIfNotExists();

        /** @Then the container should be handed over after the ping and the setup */
        self::assertSame('shared-db', $started->getName());
        self::assertCount(4, $this->client->getExecutedCommandLines());
    }

    public function testRunWhenGrantedHostsAreConfiguredWithoutDatabaseThenMySQLContainerStarts(): void
    {
        /** @Given a MySQL container with granted hosts but no database */
        $container = MySQLDockerContainer::from(image: 'mysql:8.1', client: $this->client)
            ->withName(name: 'grants-only')
            ->withGrantedHosts(hosts: ['%'])
            ->withRootPassword(rootPassword: 'root');

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries the container details */
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'grants-only',
                environment: ['MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @And the MySQL readiness check succeeds */
        $this->client->withDockerExecuteResponse(output: 'mysqld is alive');

        /** @And the database setup succeeds */
        $this->client->withDockerExecuteResponse(output: '');

        /** @When the MySQL container is started */
        $started = $container->run();

        /** @Then the container should start successfully */
        self::assertSame('grants-only', $started->getName());

        /** @And the setup should include GRANT and FLUSH but no CREATE DATABASE */
        $commandLines = $this->client->getExecutedCommandLines();
        $setupCommand = $commandLines[4];

        self::assertStringNotContainsString('CREATE DATABASE', $setupCommand);
        self::assertStringContainsString('GRANT ALL PRIVILEGES', $setupCommand);
        self::assertStringContainsString('FLUSH PRIVILEGES', $setupCommand);
    }

    public function testGetAddressWhenMySQLContainerIsSharedThenIsTheAddressOfTheExistingContainer(): void
    {
        /** @Given a MySQL container reused from another process */
        $started = SharedMySQLContainer::reusedWith(
            client: $this->client,
            database: 'shared_adm',
            hostname: 'shared-db'
        );

        /** @When reading its address */
        $address = $started->getAddress();

        /** @Then the address, the ID and the environment should be those of the existing container */
        self::assertSame('shared-db', $address->getHostname());
        self::assertSame(InspectResponseFixture::shortContainerId(), $started->getId());
        self::assertSame('shared_adm', $started->getEnvironmentVariables()->getValueBy(key: 'MYSQL_DATABASE'));
    }

    public function testRunIfNotExistsWhenMySQLContainerExistsThenReturnsItAsMySQLContainerStarted(): void
    {
        /** @Given a MySQL container */
        $container = MySQLDockerContainer::from(image: 'mysql:8.1', client: $this->client)
            ->withName(name: 'existing-db')
            ->withDatabase(database: 'my_db')
            ->withRootPassword(rootPassword: 'root');

        $this->client->withDockerLookupResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'existing-db',
                environment: ['MYSQL_DATABASE=my_db', 'MYSQL_ROOT_PASSWORD=root'],
                exposedPorts: ['3306/tcp' => (object)[]]
            )
        );

        /** @When runIfNotExists is called */
        $started = $container->runIfNotExists();

        /** @Then it should return a MySQLContainerStarted wrapping the existing container */
        self::assertSame('existing-db', $started->getName());
    }

    public function testRunWhenNeitherDatabaseNorGrantedHostsAreConfiguredThenNoSetupCommandIsIssued(): void
    {
        /** @Given a MySQL container without a database and without granted hosts */
        $container = MySQLDockerContainer::from(image: 'mysql:8.4', client: $this->client)
            ->withName(name: 'no-setup')
            ->withRootPassword(rootPassword: 'root');

        /** @And the Docker daemon creates the container */
        $this->client->withDockerCreateResponse(output: InspectResponseFixture::containerId());

        /** @And the inspect response carries only the root password */
        $this->client->withDockerInspectResponse(
            inspectResult: InspectResponseFixture::build(
                hostname: 'no-setup',
                environment: ['MYSQL_ROOT_PASSWORD=root']
            )
        );

        /** @And the MySQL readiness check succeeds */
        $this->client->withDockerExecuteResponse(output: 'mysqld is alive');

        /** @When the container is started */
        $container->run();

        /** @Then the readiness check should be the only command executed inside the container */
        self::assertCount(
            1,
            array_filter(
                $this->client->getExecutedCommandLines(),
                static fn(string $commandLine): bool => str_starts_with($commandLine, 'docker exec')
            )
        );
    }

    public static function databasesDataProvider(): array
    {
        return [
            'None'         => ['defined' => '', 'url' => 'jdbc:mysql://shared-db:3306/orders'],
            'The same one' => ['defined' => 'orders', 'url' => 'jdbc:mysql://shared-db:3306/orders'],
            'Another one'  => ['defined' => 'billing', 'url' => 'jdbc:mysql://shared-db:3306/billing']
        ];
    }

    public static function passwordsDataProvider(): array
    {
        return [
            'Plain'                 => ['password' => 'hunter2'],
            'With a quote'          => ['password' => "hunter'2"],
            'Ending in a backslash' => ['password' => 'hunter2\\']
        ];
    }

    public static function incompleteUsersDataProvider(): array
    {
        return [
            'Without a password' => ['key' => 'MYSQL_USER'],
            'Without a user'     => ['key' => 'MYSQL_PASSWORD']
        ];
    }
}
