# Docker Container

[![License](https://img.shields.io/badge/license-MIT-green)](https://github.com/tiny-blocks/docker-container/blob/main/LICENSE)

Documentation: [tiny-blocks.github.io/docker-container](https://tiny-blocks.github.io/docker-container/)

* [Overview](#overview)
* [Installation](#installation)
* [How to use](#how-to-use)
    + [Running](#running)
        - [from](#from)
        - [run](#run)
        - [runIfNotExists](#runifnotexists)
        - [runToCompletion](#runtocompletion)
    + [Configuring](#configuring)
        - [withName](#withname)
        - [withNetwork](#withnetwork)
        - [withPortMapping](#withportmapping)
        - [withEnvironmentVariable](#withenvironmentvariable)
        - [copyToContainer](#copytocontainer)
        - [withVolumeMapping](#withvolumemapping)
        - [withTmpfsMount](#withtmpfsmount)
        - [withImageUser](#withimageuser)
        - [withoutAutoRemove](#withoutautoremove)
        - [withCreateOption](#withcreateoption)
        - [withPullTimeout and withCommandTimeout](#withpulltimeout-and-withcommandtimeout)
    + [Waiting](#waiting)
        - [withWaitAfterStarted](#withwaitafterstarted)
        - [withReadiness](#withreadiness)
        - [Conditions](#conditions)
        - [Custom conditions](#custom-conditions)
        - [withWaitBeforeRun](#withwaitbeforerun)
        - [ContainerWaitForTime](#containerwaitfortime)
    + [Using a started container](#using-a-started-container)
        - [executeAfterStarted](#executeafterstarted)
        - [getAddress](#getaddress)
        - [getMappedPorts](#getmappedports)
        - [getEnvironmentVariables](#getenvironmentvariables)
        - [getLogs](#getlogs)
        - [isRunning and isHealthy](#isrunning-and-ishealthy)
        - [stop](#stop)
        - [remove and stopOnShutdown](#remove-and-stoponshutdown)
    + [MySQL](#mysql)
        - [Database and users](#database-and-users)
        - [withEphemeralStorage](#withephemeralstorage)
        - [withoutTimezoneNames](#withouttimezonenames)
        - [withReadinessTimeout](#withreadinesstimeout)
        - [getJdbcUrl](#getjdbcurl)
    + [Flyway](#flyway)
        - [withSource](#withsource)
        - [withMigrations](#withmigrations)
        - [Commands](#commands)
        - [Options](#options)
        - [cleanAndMigrateSchemas](#cleanandmigrateschemas)
        - [onlyWhenEnabled](#onlywhenenabled)
    + [Preparing a test suite](#preparing-a-test-suite)
    + [Replacing the Docker client](#replacing-the-docker-client)
* [FAQ](#faq)
* [License](#license)
* [Contributing](#contributing)

## Overview

Starts, waits for, and removes Docker containers from PHP code. It is made for integration tests that need a real
database, queue, or service, and has ready-made containers for MySQL and Flyway.

It runs the `docker` executable, so PHP needs access to one. When PHP itself runs in a container, install the Docker
CLI in its image and mount `/var/run/docker.sock`. **This gives that container control of the Docker of the host,** so
do it only in development and CI.

## Installation

```bash
composer require tiny-blocks/docker-container
```

## How to use

A definition describes the container, and `run` starts it. The same code works with PHP on the host and with PHP in a
container.

```php
<?php

declare(strict_types=1);

use TinyBlocks\DockerContainer\GenericDockerContainer;
use TinyBlocks\DockerContainer\Waits\Conditions\CommandSuccessful;
use TinyBlocks\DockerContainer\Waits\ContainerWaitForCondition;

# Describe the container, and what tells that it is ready.
$definition = GenericDockerContainer::from(image: 'redis:8-alpine')
    ->withNetwork(name: 'orders')
    ->withPortMapping(portOnHost: 0, portOnContainer: 6379)
    ->withWaitAfterStarted(
        wait: ContainerWaitForCondition::untilSatisfied(
            condition: CommandSuccessful::running(commands: ['redis-cli', 'ping'])
        )
    );

# Start it, and remove it when the PHP process ends.
$redis = $definition->run();
$redis->stopOnShutdown();

# Connect to it.
$host = $redis->getAddress()->getHostForConnection();
$port = $redis->getMappedPorts()->connectionPortOf(portOnContainer: 6379);
$connection = stream_socket_client(sprintf('tcp://%s:%d', $host, $port));

fwrite($connection, "PING\r\n");
echo fgets($connection); # +PONG
```

Each short example below continues the last complete one above it.

Every method that calls Docker raises `TinyBlocks\DockerContainer\Exceptions\DockerCommandExecutionFailed` when the
command fails, takes too long, or `docker` is missing. When their command fails, `stop` and `executeAfterStarted` return
its result instead. The message shows `***` in place of the values of environment variables and of the MySQL passwords,
so it can go to a log. What a container wrote and the commands that you pass are not masked.

### Running

#### from

Creates the definition from an image. Raises `ImageNameEmpty` when the name is empty.

```php
$alpine = GenericDockerContainer::from(image: 'alpine:3.24');
```

#### run

Starts a new container that belongs to this PHP process, and returns it once its [waits](#waiting) are over. Pass
`commands` to replace the command of the image.

```php
$persistent = $definition->withName(name: 'orders-queue')->run(commands: ['redis-server', '--appendonly', 'yes']);
```

A definition always has the same [name](#withname), and Docker accepts each name once. To run a second container of the
same definition, change the name, as above.

When the container cannot start, receive its files, or become ready, it is removed before the exception reaches you.
Without a wait, `run` does not check that the container is still up. Wait for `ContainerRunning` when it has no better
[condition](#conditions).

#### runIfNotExists

Reuses the running container of the same name, or starts it. Use it when several PHP processes need the same one, as in
parallel tests. They may call it at the same moment, and only one of them starts the container.

```php
<?php

declare(strict_types=1);

use TinyBlocks\DockerContainer\GenericDockerContainer;

$cache = GenericDockerContainer::from(image: 'redis:8-alpine')
    ->withName(name: 'orders-cache')
    ->runIfNotExists();

if (!$cache->wasReused()) {
    $cache->executeAfterStarted(commands: ['redis-cli', 'set', 'currency', 'BRL']);
}
```

`wasReused` tells whether it was already running, so the first process alone prepares it. A shared container belongs to
no process, so it has no `remove` and no `stopOnShutdown`. See [what removes it](#02-what-removes-the-containers).

**Two test runs that use the same name share the container,** and one can clean the data that the other is using. When
PHP runs in a container, add `gethostname()` to the name to separate them, as in
[Preparing a test suite](#preparing-a-test-suite).

Raises `ContainerNotReusable` when the container of that name is stopped or paused. It is left as it is, since its data
may still matter.

#### runToCompletion

Runs a container that does one job and exits, returns its output, and removes it.

```php
<?php

declare(strict_types=1);

use TinyBlocks\DockerContainer\GenericDockerContainer;
use TinyBlocks\Time\Duration;

$execution = GenericDockerContainer::from(image: 'alpine:3.24')
    ->runToCompletion(timeout: Duration::fromSeconds(seconds: 60), commands: ['echo', 'done']);

$execution->getOutput(); # done
```

Raises `ContainerExitUnsuccessful`, with the error output, when the status is not zero. Raises `ContainerWaitTimeout`
when it does not exit in time.

### Configuring

Each method returns a new definition and leaves the original unchanged, so keep what it returns. They also exist in
`MySQLDockerContainer`, except `withTmpfsMount` and `withImageUser`.

#### withName

Sets the name, which is also the host name inside Docker. Without it, a unique one is generated.

```php
<?php

declare(strict_types=1);

use TinyBlocks\DockerContainer\GenericDockerContainer;
use TinyBlocks\Time\Duration;

$definition = GenericDockerContainer::from(image: 'redis:8-alpine')->withName(name: 'orders-queue');
```

#### withNetwork

Sets the network it joins, created when it does not exist. **It is required when PHP runs in a container,** since names
resolve only inside a network. The library then connects the container of PHP to it.

```php
$definition = $definition->withNetwork(name: 'orders');
```

#### withPortMapping

Maps a port of the host to a port of the container. `0` picks a free port of the host, so parallel runs do not collide.
Call it once for each port. [getMappedPorts](#getmappedports) tells which port was picked.

```php
$definition = $definition->withPortMapping(portOnHost: 0, portOnContainer: 6379);
```

#### withEnvironmentVariable

Sets an environment variable.

```php
$definition = $definition->withEnvironmentVariable(key: 'APP_ENV', value: 'testing');
```

#### copyToContainer

Copies a file or a directory into the container before it starts, so its command already sees it. The path is one that
PHP can read, also when PHP runs in a container.

```php
$definition = $definition->copyToContainer(pathOnHost: __DIR__ . '/fixtures', pathOnContainer: '/fixtures');
```

#### withVolumeMapping

Mounts a directory of the host, so both sides see the changes of the other. **The path is one of the machine that runs
Docker.** When PHP runs in a container, its own paths are not valid there, and Docker mounts an empty directory. Use
[copyToContainer](#copytocontainer) instead.

```php
$definition = $definition->withVolumeMapping(pathOnHost: '/srv/orders', pathOnContainer: '/data');
```

#### withTmpfsMount

Keeps a directory of the container in memory. It is faster than the disk, starts empty, and is lost when the container
stops.

```php
$definition = $definition->withTmpfsMount(pathOnContainer: '/cache');
```

#### withImageUser

Runs it as the user that the image declares. By default, it runs as `root`, so it can always read the files that you
copy or mount. Use it for an image that refuses `root`, and make the files readable by that user.

```php
$definition = $definition->withImageUser();
```

#### withoutAutoRemove

Keeps the container and its logs after it stops. By default, Docker removes both as soon as it stops. Use it to find why
a container stops, and remove the container yourself afterward.

```php
$definition = $definition->withoutAutoRemove();
```

#### withCreateOption

Passes any other option of `docker create`, such as `platform`, `label`, or `shm-size`. Write its long name without the
dashes, and `true` as the value of an option that takes none. Call it once for each option.

```php
$definition = $definition
    ->withCreateOption(name: 'init', value: 'true')
    ->withCreateOption(name: 'label', value: 'team=orders');
```

#### withPullTimeout and withCommandTimeout

`withPullTimeout` limits the creation of the container, download of the image included, to 300 seconds by default.
`withCommandTimeout` limits each other Docker command that has no timeout of its own, such as a copy or
[executeAfterStarted](#executeafterstarted), to 60 seconds by default. Raise it to import a large dump.

```php
$definition = $definition
    ->withPullTimeout(timeout: Duration::fromMinutes(minutes: 10))
    ->withCommandTimeout(timeout: Duration::fromMinutes(minutes: 5));
```

Every timeout is a `Duration` of [tiny-blocks/time](https://github.com/tiny-blocks/time).

### Waiting

A container that started may not accept connections yet. Add one or more waits to the definition, and they apply in the
order they were added. A container that [runIfNotExists](#runifnotexists) reuses is not waited for, except a MySQL one
or with [withReadiness](#withreadiness).

#### withWaitAfterStarted

Waits after the start until a [condition](#conditions) holds. It is checked four times per second, for 30 seconds by
default.

```php
<?php

declare(strict_types=1);

use TinyBlocks\DockerContainer\GenericDockerContainer;
use TinyBlocks\DockerContainer\Waits\Conditions\LogMessageWritten;
use TinyBlocks\DockerContainer\Waits\ContainerWaitForCondition;
use TinyBlocks\Time\Duration;

$definition = GenericDockerContainer::from(image: 'redis:8-alpine')
    ->withWaitAfterStarted(
        wait: ContainerWaitForCondition::untilSatisfied(
            condition: LogMessageWritten::containing(message: 'Ready to accept connections')
        )->withTimeout(timeout: Duration::fromSeconds(seconds: 10))
    );

$definition->run()->stopOnShutdown();
```

Raises `ContainerWaitTimeout` when the time ends. A Docker command that a condition runs receives only the time that is
left, one second at least. One that hangs is given up, and may go on inside the container. The limit is also for a
container that the condition starts, with the download of its image.

Raises `ContainerStoppedUnexpectedly`, with the last lines of its logs, as soon as the container stops. When Docker
removes the logs before they are read, the message tells you to use [withoutAutoRemove](#withoutautoremove).

#### withReadiness

Waits until a [condition](#conditions) holds, also when [runIfNotExists](#runifnotexists) reuses the container. Every
process that shares it then receives it ready. Raises the same exceptions as
[withWaitAfterStarted](#withwaitafterstarted), and a shared container is then left as it is.

```php
<?php

declare(strict_types=1);

use TinyBlocks\DockerContainer\GenericDockerContainer;
use TinyBlocks\DockerContainer\Waits\Conditions\CommandSuccessful;
use TinyBlocks\Time\Duration;

$cache = GenericDockerContainer::from(image: 'redis:8-alpine')
    ->withName(name: 'orders-cache')
    ->withReadiness(
        timeout: Duration::fromSeconds(seconds: 10),
        condition: CommandSuccessful::running(commands: ['redis-cli', 'ping'])
    )
    ->runIfNotExists();
```

#### Conditions

| Condition                                            | Holds when                                 |
|------------------------------------------------------|--------------------------------------------|
| `CommandSuccessful::running(commands: [...])`        | The command succeeds inside the container. |
| `PortListening::on(portOnContainer: 6379)`           | The port accepts connections.              |
| `HttpSuccessful::at(path: '/', portOnContainer: 80)` | A GET request is answered with a 2xx.      |
| `LogMessageWritten::containing(message: 'Ready')`    | The logs contain the text.                 |
| `LogMessageWritten::matching(pattern: '/ready/i')`   | The logs match the regular expression.     |
| `HealthCheckPassing::ofImage()`                      | The health check of the image passes.      |
| `ContainerRunning::create()`                         | It is up in two readings, 250 ms apart.    |

`PortListening` and `HttpSuccessful` connect from PHP, so set a [network](#withnetwork) when PHP runs in a container. On
the host they raise `PortNotMapped` when the port is not [mapped](#withportmapping).

#### Custom conditions

Implement `ContainerCondition` for any other condition. It receives the started container, with all the methods of
[Using a started container](#using-a-started-container) that read it.

```php
<?php

declare(strict_types=1);

use TinyBlocks\DockerContainer\GenericDockerContainer;
use TinyBlocks\DockerContainer\InspectableContainer;
use TinyBlocks\DockerContainer\Waits\Conditions\ContainerCondition;
use TinyBlocks\DockerContainer\Waits\ContainerWaitForCondition;

final readonly class FileExists implements ContainerCondition
{
    public function __construct(private string $path)
    {
    }

    public function isSatisfiedBy(InspectableContainer $container): bool
    {
        return $container->executeAfterStarted(commands: ['test', '-f', $this->path])->isSuccessful();
    }
}

$redis = GenericDockerContainer::from(image: 'redis:8-alpine')
    ->withWaitAfterStarted(
        wait: ContainerWaitForCondition::untilSatisfied(condition: new FileExists(path: '/etc/hostname'))
    )
    ->run();
$redis->stopOnShutdown();
```

A call to `waitAfter` of your own raises `ContainerNotInspectable` when the container is not an `InspectableContainer`.

#### withWaitBeforeRun

Waits before the container is created, for another one that it depends on. `ContainerWaitForDependency` takes a
`ContainerReady`, and has the timeout and the `ContainerWaitTimeout` of the other waits.

```php
<?php

declare(strict_types=1);

use TinyBlocks\DockerContainer\GenericDockerContainer;
use TinyBlocks\DockerContainer\Waits\Conditions\MySQL\MySQLReady;
use TinyBlocks\DockerContainer\Waits\ContainerWaitForDependency;
use TinyBlocks\DockerContainer\Waits\ContainerWaitForTime;
use TinyBlocks\Time\Duration;

$mySQL = GenericDockerContainer::from(image: 'mysql:8.4')
    ->withEnvironmentVariable(key: 'MYSQL_ROOT_PASSWORD', value: 'root')
    ->run();
$mySQL->stopOnShutdown();

$worker = GenericDockerContainer::from(image: 'redis:8-alpine')
    ->withWaitBeforeRun(
        wait: ContainerWaitForDependency::untilReady(condition: MySQLReady::from(container: $mySQL))
            ->withTimeout(timeout: Duration::fromMinutes(minutes: 1))
    )
    ->run();
$worker->stopOnShutdown();
```

`MySQLReady` waits for the server of a started container. [MySQLDockerContainer](#mysql) already does this by itself.
Implement `ContainerReady`, with its method `isReady`, for any other dependency.

#### ContainerWaitForTime

A fixed pause, for either method, when nothing tells that the container is ready.

```php
$pause = ContainerWaitForTime::forDuration(duration: Duration::fromSeconds(seconds: 3));
$definition = GenericDockerContainer::from(image: 'redis:8-alpine')->withWaitAfterStarted(wait: $pause);
```

### Using a started container

#### executeAfterStarted

Runs a command inside the container. A command that fails is returned, not raised.

```php
<?php

declare(strict_types=1);

use TinyBlocks\DockerContainer\GenericDockerContainer;
use TinyBlocks\Time\Duration;

$redis = GenericDockerContainer::from(image: 'redis:8-alpine')
    ->withNetwork(name: 'orders')
    ->withPortMapping(portOnHost: 0, portOnContainer: 6379)
    ->withEnvironmentVariable(key: 'APP_ENV', value: 'testing')
    ->run();
$redis->stopOnShutdown();

$execution = $redis->executeAfterStarted(commands: ['redis-cli', 'ping']);

$execution->isSuccessful(); # true
$execution->getOutput();    # PONG
```

When the command fails, `getOutput` has its error output, or its normal output when it wrote no error.

#### getAddress

Tells where to connect. On the host you connect to `127.0.0.1` and to the mapped port. Inside Docker you connect to the
name of the container and to its own port. The methods in bold choose for you.

| Method                                             | Returns                                              |
|----------------------------------------------------|------------------------------------------------------|
| **`getHostForConnection()`**                       | The host to connect to.                              |
| **`getPorts()->getPortForConnection()`**           | The port to connect to, of the first port.           |
| `getHostname()`, `getIp()`                         | The name and the IP inside Docker.                   |
| `getPorts()->firstHostPort()`, `hostPorts()`       | The first mapped port of the host, or all of them.   |
| `getPorts()->firstExposedPort()`, `exposedPorts()` | The first port inside the container, or all of them. |

```php
$redis->getAddress()->getPorts()->firstExposedPort(); # 6379
```

#### getMappedPorts

Finds a port by the one inside the container. Use it when there is more than one.

```php
$redis->getMappedPorts()->connectionPortOf(portOnContainer: 6379); # 6379 inside Docker, such as 49154 on the host.
$redis->getMappedPorts()->hostPortOf(portOnContainer: 6379);       # The port of the host, such as 49154.
$redis->getMappedPorts()->hostPortOf(portOnContainer: 80);         # null, it is not mapped.
```

#### getEnvironmentVariables

Reads a variable, the ones of the image included. It is empty when it is not set.

```php
$redis->getEnvironmentVariables()->getValueBy(key: 'APP_ENV'); # testing
```

#### getLogs

Returns everything the container wrote so far, to both outputs. **The logs disappear when the container stops,** unless
you use [withoutAutoRemove](#withoutautoremove).

```php
str_contains($redis->getLogs(), 'Ready to accept connections'); # true
```

#### isRunning and isHealthy

Tell its state at this moment. `isHealthy` is `false` when the image has no health check.

```php
$redis->isRunning(); # true
$redis->isHealthy(); # false
```

`getId` and `getName` identify it.

#### stop

Stops it, by force after the `gracePeriod`.

```php
$redis->stop(gracePeriod: Duration::fromSeconds(seconds: 10))->isSuccessful(); # true
```

#### remove and stopOnShutdown

`remove` removes the container now, with its anonymous volumes and the networks of this process that nothing uses.
`stopOnShutdown` does the same when the PHP process ends, also after an error. It does not run when a signal ends the
process, as Ctrl+C does.

```php
$redis->remove();
$redis->isRunning(); # false
```

### MySQL

`MySQLDockerContainer` returns only when MySQL accepts connections and the database exists, both in `run` and in
`runIfNotExists`. `commands` receives arguments of the server.

```php
<?php

declare(strict_types=1);

use TinyBlocks\DockerContainer\MySQLDockerContainer;
use TinyBlocks\Time\Duration;

$definition = MySQLDockerContainer::from(image: 'mysql:8.4')
    ->withNetwork(name: 'orders')
    ->withDatabase(database: 'orders')
    ->withPortMapping(portOnHost: 0, portOnContainer: 3306)
    ->withRootPassword(rootPassword: 'root')
    ->withEphemeralStorage();

$mySQL = $definition->run();
$mySQL->stopOnShutdown();

$template = 'mysql:host=%s;port=%d;dbname=orders';
$address = $mySQL->getAddress();
$connection = new PDO(
    sprintf($template, $address->getHostForConnection(), $address->getPorts()->getPortForConnection()),
    'root',
    'root'
);

$connection->query('SELECT DATABASE()')->fetchColumn(); # orders
```

Raises `ContainerStoppedUnexpectedly` when MySQL stops while it starts, as it does without a root password.

#### Database and users

| Method                         | Sets                                                                      |
|--------------------------------|---------------------------------------------------------------------------|
| `withDatabase`                 | The database to create.                                                   |
| `withRootPassword`             | The password of `root`. It is required.                                   |
| `withUsername`, `withPassword` | Another user with access to the database, and its password. Set both.     |
| `withGrantedHosts`             | More hosts for `root`. Without a list, `%` and `172.%`.                   |
| `withTimezone`                 | The time zone, such as `America/Sao_Paulo`.                               |

```php
$definition = $definition->withUsername(user: 'app')->withPassword(password: 'secret');
```

`withGrantedHosts` closes nothing, since the image accepts `root` from any host. To restrict `root` to the hosts of the
list, also set the variable `MYSQL_ROOT_HOST` to `localhost`.

The values stay readable through [getEnvironmentVariables](#getenvironmentvariables), as `MYSQL_DATABASE`, `MYSQL_USER`,
`MYSQL_PASSWORD`, and `MYSQL_ROOT_PASSWORD`.

#### withEphemeralStorage

Keeps the data in memory and turns the binary log off. MySQL starts and writes faster, which suits tests. **The data is
lost when the container stops.**

#### withoutTimezoneNames

Starts without loading the names of the time zones, which takes a few seconds. Offsets and `withTimezone` still work.
**`CONVERT_TZ` with a name returns `NULL` without an error,** and `SET time_zone` with a name fails.

```php
$definition = $definition->withoutTimezoneNames();
```

#### withReadinessTimeout

Sets how long to wait for connections, 60 seconds by default. Raises `ContainerWaitTimeout` when the time ends.

```php
$definition = $definition->withReadinessTimeout(timeout: Duration::fromMinutes(minutes: 2));
```

#### getJdbcUrl

Returns the URL for a JDBC client in the same Docker network. Pass `options` to replace the default ones.

```php
$url = $mySQL->getJdbcUrl(options: ['useSSL' => 'false']);
# jdbc:mysql://<name of the container>:3306/orders?useSSL=false
```

### Flyway

`FlywayDockerContainer` applies the SQL migrations of a directory. Each command runs Flyway once in a new container,
blocks until it exits, and returns its output.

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
    ->withMigrations(pathOnHost: __DIR__ . '/migrations');

$flyway->migrate()->isSuccessful(); # true
```

Every command raises `ContainerExitUnsuccessful`, with the error of Flyway, when it fails, and `ContainerWaitTimeout`
when Flyway does not exit in time.

#### withSource

Tells the MySQL to migrate. It starts nothing. The first command starts that container with
[runIfNotExists](#runifnotexists), so call the same on the definition to get it for your tests. Flyway connects to its
database as `root`, and both must be on the same network.

For a database that this library does not start, leave `withSource` out. Set `FLYWAY_URL` with
`withEnvironmentVariable`, and the user with `withCredentials`.

```php
$database = $mySQL->runIfNotExists();
$database->wasReused(); # true
```

#### withMigrations

Tells the directory of the migrations. They are [copied](#copytocontainer) into the container, so the path is one that
PHP can read. Another call adds a directory to the first.

#### Commands

| Command                  | Does                                                                      |
|--------------------------|---------------------------------------------------------------------------|
| `migrate`                | Applies the pending migrations.                                           |
| `validate`               | Compares the applied migrations with the files, and fails if one changed. |
| `repair`                 | Repairs the history table, as after a migration that failed.              |
| `cleanAndMigrate`        | **Drops everything in the schema,** then applies all the migrations.      |
| `cleanAndMigrateSchemas` | The same for [several schemas](#cleanandmigrateschemas).                  |

#### Options

| Method                          | Sets                                              | Default          |
|---------------------------------|---------------------------------------------------|------------------|
| `withSchema`                    | The schema.                                       | The MySQL one    |
| `withTable`                     | The history table.                                | `schema_history` |
| `withCredentials`               | The user and the password.                        | `root`           |
| `withTimeout`                   | How long a command may take.                      | 120 seconds      |
| `withConnectRetries`            | How many times to try to connect again.           | The Flyway one   |
| `withMigrationNamingValidation` | That a badly named file is an error.              | Ignored          |
| `withEnvironmentVariable`       | Any other `FLYWAY_*` setting, or the `JAVA_ARGS`. | None             |

[withPullTimeout and withCommandTimeout](#withpulltimeout-and-withcommandtimeout) work as in the other containers.

```php
$flyway = $flyway->withMigrationNamingValidation()->withTable(table: 'orders_history');
```

#### cleanAndMigrateSchemas

Drops and migrates several schemas in one Flyway container, which is faster than one per schema. Each has its own
history table. They run in order, and the first that fails stops the others. The timeout counts per schema.

```php
$flyway->cleanAndMigrateSchemas(schemas: ['orders_0', 'orders_1'])->isSuccessful(); # true
```

Raises `SchemaListEmpty` when the list is empty.

#### onlyWhenEnabled

Runs the commands only while an environment variable is `1`, so one process of a parallel run migrates. In the others,
every command returns `null` and starts nothing, not even MySQL.

```php
$flyway->onlyWhenEnabled(variable: 'RUN_MIGRATIONS')->cleanAndMigrate(); # null, the variable is not set.
```

### Preparing a test suite

A PHPUnit bootstrap for a suite that runs in a container, with several PHP processes. Only the process with
`RUN_MIGRATIONS=1` starts and migrates MySQL. The others know its address without calling Docker.

```php
<?php

declare(strict_types=1);

use TinyBlocks\DockerContainer\FlywayDockerContainer;
use TinyBlocks\DockerContainer\MySQLDockerContainer;

# The host name is the ID of the container that runs the tests, so two runs never share a database.
$database = sprintf('orders-database-%s', gethostname());

putenv(sprintf('DATABASE_HOST=%s', $database));
$_ENV['DATABASE_HOST'] = $database;

$mySQL = MySQLDockerContainer::from(image: 'mysql:8.4')
    ->withName(name: $database)
    ->withNetwork(name: 'orders')
    ->withDatabase(database: 'orders_test')
    ->withRootPassword(rootPassword: 'root')
    ->withEphemeralStorage();

$flyway = FlywayDockerContainer::from(image: 'flyway/flyway:13.9.0-alpine')
    ->withSource(container: $mySQL)
    ->withNetwork(name: 'orders')
    ->withMigrations(pathOnHost: __DIR__ . '/migrations')
    ->onlyWhenEnabled(variable: 'RUN_MIGRATIONS');

$flyway->cleanAndMigrate();
```

When each process has a schema of its own, as in mutation testing, replace the last line by one that migrates all of
them at once:

```php
$flyway->cleanAndMigrateSchemas(schemas: ['orders_test', 'orders_test_0', 'orders_test_1']);
```

### Replacing the Docker client

Every `from` accepts a `client`, a `DockerClient` that runs the Docker commands. The default one calls the `docker`
executable. Write another to use a different engine, or to test your code without Docker.

```php
<?php

declare(strict_types=1);

use TinyBlocks\DockerContainer\DockerClient;
use TinyBlocks\DockerContainer\DockerCommand;
use TinyBlocks\DockerContainer\DockerCommandWithTimeout;
use TinyBlocks\DockerContainer\ExecutionCompleted;
use TinyBlocks\DockerContainer\GenericDockerContainer;
use TinyBlocks\Time\Duration;

final readonly class Answer implements ExecutionCompleted
{
    public function __construct(private string $output)
    {
    }

    public function getOutput(): string
    {
        return $this->output;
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
        return new Answer(output: '');
    }

    public function executeWithTimeout(DockerCommandWithTimeout $command): ExecutionCompleted
    {
        # The creation answers with the ID of the container, of 12 characters or more.
        return new Answer(output: $command->toArguments()[1] === 'create' ? '3f4e5d6c7b8a' : 'done');
    }
}

$execution = GenericDockerContainer::from(image: 'alpine:3.24', client: new FakeDockerClient())
    ->runToCompletion(timeout: Duration::fromSeconds(seconds: 60));

$execution->getOutput(); # done
```

`toArguments` returns the command line as a list, and `timeout` the time that the command may take. A command without a
timeout of its own comes through `execute`, unless the definition has
[withCommandTimeout](#withpulltimeout-and-withcommandtimeout), or it runs inside the check of a wait.

## FAQ

### 01. run or runIfNotExists?

|                       | `run`                                        | `runIfNotExists`                     |
|-----------------------|----------------------------------------------|--------------------------------------|
| Belongs to            | The process that called it.                  | All the processes that use the name. |
| The process can       | Remove it with `remove` or `stopOnShutdown`. | Ask `wasReused`.                     |
| With an existing name | Fails, since the name is taken.              | Returns the running container.       |
| Type to declare       | `DisposableContainer`                        | `SharedContainer`                    |

Use `run` for a container of one test or one process. Use `runIfNotExists` for one that is slow to start and that
parallel processes share, such as a database. What both return is also an `InspectableContainer`, and the MySQL one is a
`TinyBlocks\DockerContainer\MySQL\MySQLContainerStarted`.

### 02. What removes the containers?

| PHP runs       | `stopOnShutdown` | Shared, or after Ctrl+C                  |
|----------------|------------------|------------------------------------------|
| In a container | When PHP ends    | When the container of PHP exits          |
| On the host    | When PHP ends    | Nothing. They stay until you remove them |

In a container, the library also starts one small `docker:cli` container. It waits for the container of PHP to exit, and
then removes the containers that PHP created and its networks that nothing uses. It finds the container of PHP by its
host name. If you set one, use the name of the container.

On the host, find what is left by the label of the library:
`docker ps --all --filter label=tiny-blocks.docker-container=true`.

## License

**Docker Container** is licensed under [MIT](LICENSE).

## Contributing

Please follow the [contributing guidelines](https://github.com/tiny-blocks/.github/blob/main/CONTRIBUTING.md) to
contribute to the project.
