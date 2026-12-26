# Docker Container

[![License](https://img.shields.io/badge/license-MIT-green)](https://github.com/tiny-blocks/docker-container/blob/main/LICENSE)

* [Overview](#overview)
* [Installation](#installation)
* [How to use](#how-to-use)
    + [Running a container](#running-a-container)
    + [Configuring a container](#configuring-a-container)
    + [Connecting to a container](#connecting-to-a-container)
    + [Waiting until it is ready](#waiting-until-it-is-ready)
    + [Sharing a container](#sharing-a-container)
    + [Running to completion](#running-to-completion)
    + [MySQL](#mysql)
    + [Migrations with Flyway](#migrations-with-flyway)
        - [Migrating several schemas](#migrating-several-schemas)
        - [Migrating in one process only](#migrating-in-one-process-only)
    + [Preparing the database of a test suite](#preparing-the-database-of-a-test-suite)
    + [Using another Docker client](#using-another-docker-client)
    + [Handling failures](#handling-failures)
* [FAQ](#faq)
* [License](#license)
* [Contributing](#contributing)

## Overview

Starts, waits for, and removes Docker containers from PHP code. It is made for integration tests that need a real
database, queue, or service, and has ready-made containers for MySQL and Flyway.

It runs the `docker` executable, so PHP needs access to one. When PHP itself runs in a container, install the Docker
CLI in its image and mount `/var/run/docker.sock`. This gives that container control of the Docker of the host, so do it
only in development and CI.

## Installation

```bash
composer require tiny-blocks/docker-container
```

## How to use

### Running a container

`run` starts a new container that belongs to this PHP process. Call `stopOnShutdown` to remove it when the process
ends.

```php
<?php

declare(strict_types=1);

use TinyBlocks\DockerContainer\GenericDockerContainer;

$redis = GenericDockerContainer::from(image: 'redis:8-alpine')->run();
$redis->stopOnShutdown();

$execution = $redis->executeAfterStarted(commands: ['redis-cli', 'ping']);

$execution->isSuccessful(); # true
$execution->getOutput();    # PONG
```

To replace the command of the image, pass it as `run(commands: ['redis-server', '--appendonly', 'yes'])`.

| Method of a started container  | Does                                                                          |
|--------------------------------|-------------------------------------------------------------------------------|
| `executeAfterStarted`          | Runs a command inside it. A command that fails is returned, not raised.       |
| `getLogs`                      | Returns what it wrote to both outputs.                                        |
| `isRunning`, `isHealthy`       | Tells its state. `isHealthy` is `false` when the image has no health check.   |
| `getId`, `getName`             | Identifies it.                                                                |
| `getAddress`, `getMappedPorts` | Tells [where to connect](#connecting-to-a-container).                         |
| `getEnvironmentVariables`      | Reads a variable with `getValueBy(key: 'APP_ENV')`, empty when it is not set. |
| `stop`                         | Stops it, by force after the `gracePeriod`.                                   |
| `remove`                       | Removes it and its anonymous volumes.                                         |
| `stopOnShutdown`               | Removes it when the PHP process ends.                                         |

### Configuring a container

Each `with` method returns a new definition and leaves the original unchanged, so keep what it returns.

```php
<?php

declare(strict_types=1);

use TinyBlocks\DockerContainer\GenericDockerContainer;

$rabbit = GenericDockerContainer::from(image: 'rabbitmq:4-management-alpine')
    ->withName(name: 'orders-queue')
    ->withNetwork(name: 'orders')
    ->withPortMapping(portOnHost: 0, portOnContainer: 5672)
    ->withEnvironmentVariable(key: 'RABBITMQ_DEFAULT_USER', value: 'orders')
    ->run();
```

| Method                    | Sets                                                                                        | Default           |
|---------------------------|---------------------------------------------------------------------------------------------|-------------------|
| `withName`                | The name of the container.                                                                  | A generated one   |
| `withNetwork`             | The network it joins, created when it does not exist.                                       | The one of Docker |
| `withPortMapping`         | A port of the host. `0` picks a free one, which avoids collisions.                          | None              |
| `withEnvironmentVariable` | An environment variable.                                                                    | None              |
| `withVolumeMapping`       | A directory of the host mounted inside.                                                     | None              |
| `withTmpfsMount`          | A directory in memory, lost when it stops.                                                  | None              |
| `copyToContainer`         | Files copied into it before it starts.                                                      | None              |
| `withImageUser`           | That it runs as the user of the image, which must be able to read the files copied into it. | `root`            |
| `withoutAutoRemove`       | That it and its logs stay after it stops.                                                   | Removed           |
| `withPullTimeout`         | How long creating it may take, image download included.                                     | 300 seconds       |
| `withCommandTimeout`      | How long any other Docker command may take.                                                 | 60 seconds        |
| `withWaitBeforeRun`       | What to wait for before it starts.                                                          | Nothing           |
| `withWaitAfterStarted`    | What to [wait for](#waiting-until-it-is-ready) after it starts.                             | Nothing           |

Every timeout is a `Duration` of [tiny-blocks/time](https://github.com/tiny-blocks/time). The MySQL container has the
same methods, except `withTmpfsMount` and `withImageUser`. It replaces `withWaitAfterStarted` with a wait of its own.

### Connecting to a container

On the host you connect to `127.0.0.1` and the mapped port. Inside Docker you connect to the name of the container and
its own port. These methods answer the right one for where PHP runs, so the same tests work in both.

```php
<?php

declare(strict_types=1);

use TinyBlocks\DockerContainer\GenericDockerContainer;

$rabbit = GenericDockerContainer::from(image: 'rabbitmq:4-management-alpine')
    ->withNetwork(name: 'orders')
    ->withPortMapping(portOnHost: 0, portOnContainer: 5672)
    ->withPortMapping(portOnHost: 0, portOnContainer: 15672)
    ->run();

$host = $rabbit->getAddress()->getHostForConnection();
$port = $rabbit->getMappedPorts()->connectionPortOf(portOnContainer: 5672);
```

Set a network when PHP runs in a container, since names resolve only inside one. The library connects the container of
PHP to it.

| Method                                                       | Returns                                                            |
|--------------------------------------------------------------|--------------------------------------------------------------------|
| `getMappedPorts()->connectionPortOf`                         | The port to connect to. On the host, `null` when it is not mapped. |
| `getMappedPorts()->hostPortOf`                               | The port on the host, or `null` when it is not mapped.             |
| `getAddress()->getHostForConnection`                         | The host to connect to.                                            |
| `getAddress()->getHostname`, `getIp`                         | The name and the IP inside Docker.                                 |
| `getAddress()->getPorts()->getPortForConnection`             | The port to connect to, of the first port of the container.        |
| `getAddress()->getPorts()->firstHostPort`, `hostPorts`       | The first port on the host, or all of them.                        |
| `getAddress()->getPorts()->firstExposedPort`, `exposedPorts` | The first port inside the container, or all of them.               |

### Waiting until it is ready

A container that started may not accept connections yet. Register a condition, and `run` returns only when it holds.

```php
<?php

declare(strict_types=1);

use TinyBlocks\DockerContainer\GenericDockerContainer;
use TinyBlocks\DockerContainer\Waits\Conditions\CommandSuccessful;
use TinyBlocks\DockerContainer\Waits\ContainerWaitForCondition;
use TinyBlocks\Time\Duration;

$redis = GenericDockerContainer::from(image: 'redis:8-alpine')
    ->withWaitAfterStarted(
        wait: ContainerWaitForCondition::untilSatisfied(
            condition: CommandSuccessful::running(commands: ['redis-cli', 'ping'])
        )->withTimeout(timeout: Duration::fromSeconds(seconds: 10))
    )
    ->run();
```

| Condition                                            | Holds when                                 |
|------------------------------------------------------|--------------------------------------------|
| `CommandSuccessful::running(commands: [...])`        | The command succeeds inside the container. |
| `PortListening::on(portOnContainer: 6379)`           | The port accepts connections.              |
| `HttpSuccessful::at(path: '/', portOnContainer: 80)` | A GET request is answered with a 2xx.      |
| `LogMessageWritten::containing(message: 'Ready')`    | The logs contain the text.                 |
| `LogMessageWritten::matching(pattern: '/ready/i')`   | The logs match the regular expression.     |
| `HealthCheckPassing::ofImage()`                      | The health check of the image passes.      |

Implement `ContainerCondition` for any other. `PortListening` and `HttpSuccessful` connect from PHP, so map the port
on the host or set a network inside Docker.

The timeout is 30 seconds by default. When it ends, or when the container stops first, the wait raises an exception and
the container is removed.

| Other wait                                                  | Use                                                 |
|-------------------------------------------------------------|-----------------------------------------------------|
| `ContainerWaitForDependency::untilReady(condition: $ready)` | Before a container starts, to wait for another one. |
| `ContainerWaitForTime::forDuration(duration: $duration)`    | A fixed pause, when nothing tells it is ready.      |

A dependency is a `ContainerReady`, such as `MySQLReady::from(container: $mySQL)` for a MySQL container that is running.

### Sharing a container

`runIfNotExists` reuses the running container of the same name, or starts it. Use it when several PHP processes need the
same one, as in parallel tests. Processes that call it at the same moment are safe.

```php
<?php

declare(strict_types=1);

use TinyBlocks\DockerContainer\GenericDockerContainer;

$redis = GenericDockerContainer::from(image: 'redis:8-alpine')
    ->withName(name: 'orders-cache')
    ->runIfNotExists();

if (!$redis->wasReused()) {
    $redis->executeAfterStarted(commands: ['redis-cli', 'set', 'currency', 'BRL']);
}
```

Two test runs on the same machine that use the same name share the container, so one can clean the data the other is
using. When the tests run inside Docker, add `gethostname()` to the name to separate them, as in
[Preparing the database of a test suite](#preparing-the-database-of-a-test-suite).

No process owns a shared container, so it has no `remove` and no `stopOnShutdown`. See
[what removes it](#01-what-removes-the-containers).

The waits of the definition apply only when the container is started, not when it is reused.

A container of that name that is stopped or paused raises `ContainerNotReusable` and is left as it is.

### Running to completion

`runToCompletion` runs a container that does one job and exits. It returns the output and removes the container.

```php
<?php

declare(strict_types=1);

use TinyBlocks\DockerContainer\GenericDockerContainer;
use TinyBlocks\Time\Duration;

$execution = GenericDockerContainer::from(image: 'alpine:3.24')
    ->runToCompletion(timeout: Duration::fromSeconds(seconds: 60), commands: ['echo', 'done']);

$execution->getOutput(); # done
```

A status other than zero raises `ContainerExitUnsuccessful` with the error output.

### MySQL

`MySQLDockerContainer` returns only when MySQL accepts connections and the database exists. The root password is
required.

```php
<?php

declare(strict_types=1);

use TinyBlocks\DockerContainer\MySQLDockerContainer;

$mySQL = MySQLDockerContainer::from(image: 'mysql:8.4')
    ->withNetwork(name: 'orders')
    ->withDatabase(database: 'orders')
    ->withPortMapping(portOnHost: 0, portOnContainer: 3306)
    ->withRootPassword(rootPassword: 'root')
    ->withEphemeralStorage()
    ->run();
$mySQL->stopOnShutdown();

$template = 'mysql:host=%s;port=%d;dbname=orders';
$address = $mySQL->getAddress();
$connection = new PDO(
    sprintf($template, $address->getHostForConnection(), $address->getPorts()->getPortForConnection()),
    'root',
    'root'
);
```

| Method                         | Sets                                                                                 |
|--------------------------------|--------------------------------------------------------------------------------------|
| `withDatabase`                 | The database to create.                                                              |
| `withRootPassword`             | The password of `root`.                                                              |
| `withUsername`, `withPassword` | Another user and its password.                                                       |
| `withGrantedHosts`             | The hosts from which `root` may connect, `%` and `172.%` when called without a list. |
| `withTimezone`                 | The time zone, such as `America/Sao_Paulo`.                                          |
| `withReadinessTimeout`         | How long to wait for connections, 60 seconds by default.                             |
| `withEphemeralStorage`         | That the data stays in memory, which makes tests faster.                             |

With `withEphemeralStorage` the data is lost when the container stops. `runIfNotExists` works as in any
[shared container](#sharing-a-container).

`getJdbcUrl()` returns the URL for a JDBC client in the same Docker network. It takes other `options` in place of the
default ones.

### Migrations with Flyway

`FlywayDockerContainer` applies the SQL migrations of a directory. `withSource` receives the definition of the MySQL
container. The first command starts it with `runIfNotExists`, and Flyway connects as `root`.

```php
<?php

declare(strict_types=1);

use TinyBlocks\DockerContainer\FlywayDockerContainer;
use TinyBlocks\DockerContainer\MySQLDockerContainer;

$mySQL = MySQLDockerContainer::from(image: 'mysql:8.4')
    ->withName(name: 'orders-database')
    ->withNetwork(name: 'orders')
    ->withDatabase(database: 'orders')
    ->withRootPassword(rootPassword: 'root');

$flyway = FlywayDockerContainer::from(image: 'flyway/flyway:13.9.0-alpine')
    ->withSource(container: $mySQL)
    ->withNetwork(name: 'orders')
    ->withMigrations(pathOnHost: '/app/database/migrations');

echo $flyway->migrate()->getOutput();
```

Both must be on the same network. Each command blocks until Flyway exits and raises `ContainerExitUnsuccessful` with
the error of Flyway when it fails.

| Command                  | Does                                                                 |
|--------------------------|----------------------------------------------------------------------|
| `migrate`                | Applies the pending migrations.                                      |
| `validate`               | Compares the applied migrations with the files.                      |
| `repair`                 | Repairs the history table.                                           |
| `cleanAndMigrate`        | **Drops everything in the schema**, then applies all the migrations. |
| `cleanAndMigrateSchemas` | The same for [several schemas](#migrating-several-schemas).          |

| Method                          | Sets                                                               | Default          |
|---------------------------------|--------------------------------------------------------------------|------------------|
| `withTable`                     | The history table.                                                 | `schema_history` |
| `withSchema`                    | The schema.                                                        | The MySQL one    |
| `withCredentials`               | The user and the password.                                         | `root`           |
| `withTimeout`                   | How long a command may take.                                       | 120 seconds      |
| `withPullTimeout`               | How long creating the container may take, image download included. | 300 seconds      |
| `withCommandTimeout`            | How long any other Docker command may take.                        | 60 seconds       |
| `withConnectRetries`            | How many times to try to connect again.                            | The Flyway one   |
| `withMigrationNamingValidation` | That a badly named file is an error instead of being ignored.      | Ignored          |
| `withEnvironmentVariable`       | Any other `FLYWAY_*` setting.                                      | None             |

#### Migrating several schemas

Parallel tests often use one schema per process. `cleanAndMigrateSchemas` prepares all of them in one Flyway run, and
each has its own history table. The timeout counts per schema.

```php
$flyway->cleanAndMigrateSchemas(schemas: ['orders_0', 'orders_1']);
```

#### Migrating in one process only

`onlyWhenEnabled` returns a `FlywayContainerGated` with the same commands. They run only while the environment variable
is `1`. Otherwise they return `null` and start nothing, not even MySQL.

```php
$flyway->onlyWhenEnabled(variable: 'RUN_MIGRATIONS')->cleanAndMigrate();
```

### Preparing the database of a test suite

A PHPUnit bootstrap for a suite that runs inside Docker, with several PHP processes. Only the process with
`RUN_MIGRATIONS=1` starts and migrates MySQL. The others know its address without calling Docker.

```php
<?php

declare(strict_types=1);

use TinyBlocks\DockerContainer\FlywayDockerContainer;
use TinyBlocks\DockerContainer\MySQLDockerContainer;

# The host name is the ID of the container that runs the tests, so two runs never share a database.
$database = sprintf('orders-database-%s', gethostname());

putenv(sprintf('DATABASE_HOST=%s', $database));

$mySQL = MySQLDockerContainer::from(image: 'mysql:8.4')
    ->withName(name: $database)
    ->withNetwork(name: 'orders')
    ->withDatabase(database: 'orders_test')
    ->withRootPassword(rootPassword: 'root')
    ->withEphemeralStorage();

FlywayDockerContainer::from(image: 'flyway/flyway:13.9.0-alpine')
    ->withSource(container: $mySQL)
    ->withNetwork(name: 'orders')
    ->withMigrations(pathOnHost: sprintf('%s/../database/migrations', __DIR__))
    ->onlyWhenEnabled(variable: 'RUN_MIGRATIONS')
    ->cleanAndMigrate();
```

### Using another Docker client

Every `from` accepts a `DockerClient`, which runs the Docker commands. Write one to use another engine, or to test your
code without Docker.

```php
<?php

declare(strict_types=1);

use TinyBlocks\DockerContainer\DockerClient;
use TinyBlocks\DockerContainer\DockerCommand;
use TinyBlocks\DockerContainer\DockerCommandWithTimeout;
use TinyBlocks\DockerContainer\ExecutionCompleted;
use TinyBlocks\DockerContainer\GenericDockerContainer;

final readonly class Answer implements ExecutionCompleted
{
    public function getOutput(): string
    {
        return 'done';
    }

    public function isSuccessful(): bool
    {
        return true;
    }
}

final readonly class FakeDockerClient implements DockerClient
{
    public function execute(DockerCommand $command): ExecutionCompleted
    {
        # $command->toArguments() is the command line, as a list.
        return new Answer();
    }

    public function executeWithTimeout(DockerCommandWithTimeout $command): ExecutionCompleted
    {
        # $command->timeout() is the time it may take.
        return new Answer();
    }
}

$container = GenericDockerContainer::from(image: 'alpine:3.24', client: new FakeDockerClient());
```

### Handling failures

| Exception                      | Raised when                                                                    |
|--------------------------------|--------------------------------------------------------------------------------|
| `ImageNameEmpty`               | The image name is empty.                                                       |
| `PortNotMapped`                | A wait needs a port that is not mapped to the host.                            |
| `SchemaListEmpty`              | `cleanAndMigrateSchemas` receives an empty list.                               |
| `ContainerNotReusable`         | `runIfNotExists` finds a stopped or paused container of that name.             |
| `ContainerWaitTimeout`         | A container is not ready, or does not exit, in time.                           |
| `ContainerNotInspectable`      | A condition is awaited on a `ContainerStarted` class of your own.              |
| `ContainerExitUnsuccessful`    | A container run to completion exits with a status other than zero.             |
| `ContainerStoppedUnexpectedly` | A container stops while it is being waited for. The message has its last logs. |
| `DockerCommandExecutionFailed` | A Docker command fails, takes too long, or `docker` is missing.                |

Values of environment variables and the MySQL password appear as `***` in the messages. What a container wrote is not
masked.

## FAQ

### 01. What removes the containers?

`stopOnShutdown` removes the container when the PHP process ends. PHP does not run it when a signal ends the process,
as Ctrl+C does.

When PHP runs inside Docker, the library also starts a small container that waits for the container of PHP to exit and
then removes everything this process created. It covers shared containers and Ctrl+C. It finds the container of PHP by
its host name, so if you set a host name, use the name of the container.

On the host, a shared container, or any container after Ctrl+C, stays until you remove it. Every container and network
of the library has the label `tiny-blocks.docker-container=true`. List the containers with
`docker ps --all --filter label=tiny-blocks.docker-container=true`.

### 02. Why does the container stop and its logs disappear?

Docker removes the container, with its logs, as soon as it stops. Add `withoutAutoRemove()` while you look for the
cause, and remove the container yourself afterwards.

## License

**Docker Container** is licensed under [MIT](LICENSE).

## Contributing

Please follow the [contributing guidelines](https://github.com/tiny-blocks/.github/blob/main/CONTRIBUTING.md) to
contribute to the project.
