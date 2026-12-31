# Docker Container

[![License](https://img.shields.io/badge/license-MIT-green)](https://github.com/tiny-blocks/docker-container/blob/main/LICENSE)

* [Overview](#overview)
* [Installation](#installation)
* [How to use](#how-to-use)
    + [GenericDockerContainer](#genericdockercontainer)
    + [ContainerStarted](#containerstarted)
    + [InspectableContainer](#inspectablecontainer)
    + [DisposableContainer](#disposablecontainer)
    + [SharedContainer](#sharedcontainer)
    + [ExecutionCompleted](#executioncompleted)
    + [Address](#address)
    + [Ports](#ports)
    + [MappedPorts](#mappedports)
    + [EnvironmentVariables](#environmentvariables)
    + [ContainerWaitForCondition](#containerwaitforcondition)
    + [ContainerWaitForDependency](#containerwaitfordependency)
    + [ContainerWaitForTime](#containerwaitfortime)
    + [ContainerWaitAfterStarted](#containerwaitafterstarted)
    + [ContainerWaitBeforeStarted](#containerwaitbeforestarted)
    + [CommandSuccessful](#commandsuccessful)
    + [PortListening](#portlistening)
    + [HttpSuccessful](#httpsuccessful)
    + [LogMessageWritten](#logmessagewritten)
    + [HealthCheckPassing](#healthcheckpassing)
    + [ContainerRunning](#containerrunning)
    + [ContainerCondition](#containercondition)
    + [MySQLReady](#mysqlready)
    + [ContainerReady](#containerready)
    + [MySQLDockerContainer](#mysqldockercontainer)
    + [MySQLContainerStarted](#mysqlcontainerstarted)
    + [FlywayDockerContainer](#flywaydockercontainer)
    + [FlywayContainerGated](#flywaycontainergated)
    + [DockerClient](#dockerclient)
    + [DockerCommand](#dockercommand)
    + [DockerCommandWithTimeout](#dockercommandwithtimeout)
* [FAQ](#faq)
* [License](#license)
* [Contributing](#contributing)

## Overview

[Docker Container](https://tiny-blocks.github.io/docker-container/) starts, waits for, and removes Docker containers
from PHP code. It is made for integration tests that need a real database, queue, or service, and has ready-made
containers for MySQL and Flyway.

It runs the `docker` executable, so PHP needs access to one. When PHP itself runs in a container, install the Docker CLI
in its image and mount `/var/run/docker.sock`. **This gives that container control of the Docker of the host,** so do it
only in development and CI.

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
    ->withEnvironmentVariable(key: 'APP_ENV', value: 'testing')
    ->withWaitAfterStarted(
        wait: ContainerWaitForCondition::untilSatisfied(
            condition: CommandSuccessful::running(commands: ['redis-cli', 'ping'])
        )
    );

# Start it, and remove it when the PHP process ends.
$redis = $definition->run();
$redis->stopOnShutdown();

# Connect to it.
$host = $redis->address()->hostForConnection();
$port = $redis->mappedPorts()->connectionPortOf(portOnContainer: 6379);
$connection = stream_socket_client(sprintf('tcp://%s:%d', $host, $port));

fwrite($connection, "PING\r\n");
trim(fgets($connection)); # +PONG
```

The short examples below use this `$definition` and this `$redis`. The classes are in `TinyBlocks\DockerContainer`, the
waits in its namespace `Waits`, and the conditions in `Waits\Conditions`. Every timeout is a `Duration` of
[tiny-blocks/time](https://github.com/tiny-blocks/time).

The exceptions are in `TinyBlocks\DockerContainer\Exceptions`. Every method that calls Docker raises
`DockerCommandExecutionFailed` when the command fails, takes too long, or `docker` is missing. When their command fails,
[ContainerStarted::stop](#containerstartedstop) and
[ContainerStarted::executeAfterStarted](#containerstartedexecuteafterstarted) return its result instead. The message
shows `***` in place of the values of environment variables and of the MySQL passwords, so it can go to a log. What a
container wrote and the commands that you pass are not masked.

### GenericDockerContainer

The definition of a container of any image. Each `with` method returns a new definition and leaves the original
unchanged, so keep what it returns.

#### GenericDockerContainer::from

Creates the definition from an image. It also accepts a [DockerClient](#dockerclient).

```php
$alpine = GenericDockerContainer::from(image: 'alpine:3.24');
```

Raises `ImageNameEmpty` when the name is empty.

#### GenericDockerContainer::withName

Sets the name, which is also the host name inside Docker. Without it, a unique one is generated.

```php
$definition = $definition->withName(name: 'orders-queue');
```

#### GenericDockerContainer::withNetwork

Sets the network it joins, created when it does not exist. **It is required when PHP runs in a container,** since names
resolve only inside a network. The library then connects the container of PHP to it.

```php
$definition = $definition->withNetwork(name: 'orders');
```

#### GenericDockerContainer::withPortMapping

Maps a port of the host to a port of the container. `0` picks a free port of the host, so parallel runs do not collide.
Call it once for each port. [MappedPorts](#mappedports) tells which port was picked.

```php
$definition = $definition->withPortMapping(portOnHost: 0, portOnContainer: 6379);
```

#### GenericDockerContainer::withEnvironmentVariable

Sets an environment variable.

```php
$definition = $definition->withEnvironmentVariable(key: 'APP_ENV', value: 'testing');
```

#### GenericDockerContainer::copyToContainer

Copies a file or a directory into the container before it starts, so its command already sees it. The path is one that
PHP can read, also when PHP runs in a container. A directory goes inside the one of the container when that one already
exists. End its path with `/.` to copy only its files.

```php
$definition = $definition->copyToContainer(pathOnHost: __DIR__ . '/fixtures', pathOnContainer: '/fixtures');
```

#### GenericDockerContainer::withVolumeMapping

Mounts a directory of the host, so both sides see the changes of the other. **The path is one of the machine that runs
Docker.** When PHP runs in a container, its own paths are not valid there, and Docker mounts an empty directory. Use
[GenericDockerContainer::copyToContainer](#genericdockercontainercopytocontainer) instead.

```php
$definition = $definition->withVolumeMapping(pathOnHost: '/srv/orders', pathOnContainer: '/data');
```

#### GenericDockerContainer::withTmpfsMount

Keeps a directory of the container in memory. It is faster than the disk, starts empty, and is lost when the container
stops. The files that [GenericDockerContainer::copyToContainer](#genericdockercontainercopytocontainer) puts there are
not seen.

```php
$definition = $definition->withTmpfsMount(pathOnContainer: '/cache');
```

#### GenericDockerContainer::withImageUser

Runs it as the user that the image declares. By default, it runs as `root`, so it can always read the files that you
copy or mount. Use it for an image that refuses `root`, and make the files readable by that user.

```php
$definition = $definition->withImageUser();
```

#### GenericDockerContainer::withoutAutoRemove

Keeps the container and its logs after it stops. By default, Docker removes both as soon as it stops. Use it to find why
a container stops, and remove the container yourself afterward.

```php
$definition = $definition->withoutAutoRemove();
```

#### GenericDockerContainer::withCreateOption

Passes any other option of `docker create`, such as `platform`, `label`, or `shm-size`. Write its long name without the
dashes, and `true` as the value of an option that takes none. Call it once for each option.

```php
$definition = $definition
    ->withCreateOption(name: 'init', value: 'true')
    ->withCreateOption(name: 'label', value: 'team=orders');
```

#### GenericDockerContainer::withPullTimeout

Limits the creation of the container, download of the image included, to 300 seconds by default.

```php
$definition = $definition->withPullTimeout(timeout: Duration::fromMinutes(minutes: 10));
```

#### GenericDockerContainer::withCommandTimeout

Limits each other Docker command that has no timeout of its own, such as a copy or
[ContainerStarted::executeAfterStarted](#containerstartedexecuteafterstarted), to 60 seconds by default. Raise it to
import a large dump. A command that reaches the limit is given up, and may go on inside the container.

```php
$definition = $definition->withCommandTimeout(timeout: Duration::fromMinutes(minutes: 5));
```

#### GenericDockerContainer::withWaitBeforeRun

Waits before the container is created, for another one that it depends on. It takes a
[ContainerWaitBeforeStarted](#containerwaitbeforestarted), such as
[ContainerWaitForDependency](#containerwaitfordependency). Several waits apply in the order they were added.

```php
$isReady = MySQLReady::from(container: $mySQL);
$definition = $definition->withWaitBeforeRun(wait: ContainerWaitForDependency::untilReady(condition: $isReady));
```

#### GenericDockerContainer::withWaitAfterStarted

Waits after the start, since a container that started may not accept connections yet. It takes a
[ContainerWaitAfterStarted](#containerwaitafterstarted), such as
[ContainerWaitForCondition](#containerwaitforcondition). Several waits apply in the order they were added.

```php
$wait = ContainerWaitForCondition::untilSatisfied(condition: PortListening::on(portOnContainer: 6379));
$definition = $definition->withWaitAfterStarted(wait: $wait);
```

A container that [GenericDockerContainer::runIfNotExists](#genericdockercontainerrunifnotexists) reuses is not waited
for. Use [GenericDockerContainer::withReadiness](#genericdockercontainerwithreadiness) for that.

#### GenericDockerContainer::withReadiness

Waits until a [ContainerCondition](#containercondition) holds, also when
[GenericDockerContainer::runIfNotExists](#genericdockercontainerrunifnotexists) reuses the container. Every process that
shares it then receives it ready. It applies after the waits of
[GenericDockerContainer::withWaitAfterStarted](#genericdockercontainerwithwaitafterstarted).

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

Raises the same exceptions as [ContainerWaitForCondition](#containerwaitforcondition). A shared container is then left
as it is.

#### GenericDockerContainer::run

Starts a new container that belongs to this PHP process, and returns it once its waits are over. The result is a
[DisposableContainer](#disposablecontainer) and an [InspectableContainer](#inspectablecontainer). Pass `commands` to
replace the command of the image.

```php
$persistent = $definition->withName(name: 'orders-queue')->run(commands: ['redis-server', '--appendonly', 'yes']);
```

A definition always has the same name, and Docker accepts each name once. To run a second container of the same
definition, change the name, as above.

When the container cannot start, receive its files, or become ready, it is removed before the exception reaches you.
Without a wait, `run` does not check that the container is still up. Wait for [ContainerRunning](#containerrunning) when
it has no better condition.

#### GenericDockerContainer::runIfNotExists

Reuses the running container of the same name, or starts it. The result is a [SharedContainer](#sharedcontainer) and an
[InspectableContainer](#inspectablecontainer). Use it when several PHP processes need the same one, as in parallel
tests. They may call it at the same moment, and only one of them starts the container.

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

A shared container belongs to no process, so it has no `remove` and no `stopOnShutdown`. See
[what removes it](#02-what-removes-the-containers).

**Two test runs that use the same name share the container,** and one can clean the data that the other is using. When
PHP runs in a container, add `gethostname()` to the name to separate them, as in the
[example of a test suite](#03-how-do-i-prepare-a-test-suite).

Raises `ContainerNotReusable` when the container of that name is stopped or paused. It is left as it is, since its data
may still matter.

#### GenericDockerContainer::runToCompletion

Runs a container that does one job and exits, returns its output as an [ExecutionCompleted](#executioncompleted), and
removes it.

```php
<?php

declare(strict_types=1);

use TinyBlocks\DockerContainer\GenericDockerContainer;
use TinyBlocks\Time\Duration;

$execution = GenericDockerContainer::from(image: 'alpine:3.24')
    ->runToCompletion(timeout: Duration::fromSeconds(seconds: 60), commands: ['echo', 'done']);

$execution->output(); # done
```

Raises `ContainerExitUnsuccessful`, with the error output, when the status is not zero. Raises `ContainerWaitTimeout`
when it does not exit in time.

### ContainerStarted

The interface of every started container. [InspectableContainer](#inspectablecontainer),
[DisposableContainer](#disposablecontainer), [SharedContainer](#sharedcontainer), and
[MySQLContainerStarted](#mysqlcontainerstarted) extend it.

#### ContainerStarted::id

Returns the ID, in its short form of 12 characters.

```php
strlen($redis->id()); # 12
```

#### ContainerStarted::name

Returns the name.

```php
$definition->withName(name: 'orders-queue')->run()->name(); # orders-queue
```

#### ContainerStarted::address

Returns the [Address](#address), which tells where to connect.

```php
$redis->address()->ports()->firstExposedPort(); # 6379
```

#### ContainerStarted::environmentVariables

Returns the [EnvironmentVariables](#environmentvariables), the ones of the image included.

```php
$redis->environmentVariables()->valueBy(key: 'APP_ENV'); # testing
```

#### ContainerStarted::executeAfterStarted

Runs a command inside the container, and returns an [ExecutionCompleted](#executioncompleted). A command that fails is
returned, not raised.

```php
$execution = $redis->executeAfterStarted(commands: ['redis-cli', 'ping']);
$execution->isSuccessful(); # true
$execution->output();       # PONG
```

#### ContainerStarted::stop

Stops it, by force after the `gracePeriod`, and returns an [ExecutionCompleted](#executioncompleted).

```php
$redis->stop(gracePeriod: Duration::fromSeconds(seconds: 10))->isSuccessful(); # true
```

### InspectableContainer

A [ContainerStarted](#containerstarted) whose state can be read at any moment. Every container that the library starts
or reuses is one.

#### InspectableContainer::isRunning

Tells whether it is running at this moment.

```php
$redis->isRunning(); # true
```

#### InspectableContainer::isHealthy

Tells whether its health check passes at this moment. It is `false` when the image has no health check.

```php
$redis->isHealthy(); # false
```

#### InspectableContainer::mappedPorts

Returns the [MappedPorts](#mappedports), which find a port by the one inside the container.

```php
$redis->mappedPorts()->hostPortOf(portOnContainer: 80); # null
```

#### InspectableContainer::logs

Returns everything the container wrote so far, to both outputs. **The logs disappear when the container stops,** unless
you use [GenericDockerContainer::withoutAutoRemove](#genericdockercontainerwithoutautoremove).

```php
str_contains($redis->logs(), 'Ready to accept connections'); # true
```

### DisposableContainer

A [ContainerStarted](#containerstarted) that belongs to this PHP process alone, so the process can remove it.
[GenericDockerContainer::run](#genericdockercontainerrun) returns it.

#### DisposableContainer::remove

Removes the container now, with its anonymous volumes and the networks of this process that nothing uses.

```php
$redis->remove();
$redis->isRunning(); # false
```

#### DisposableContainer::stopOnShutdown

Does the same as [DisposableContainer::remove](#disposablecontainerremove) when the PHP process ends, also after an
error. It does not run when a signal ends the process, as Ctrl+C does. A removal that fails then goes to the error log
of PHP.

```php
$redis->stopOnShutdown();
```

### SharedContainer

A [ContainerStarted](#containerstarted) that every process that uses its name shares.
[GenericDockerContainer::runIfNotExists](#genericdockercontainerrunifnotexists) returns it.

#### SharedContainer::wasReused

Tells whether it was already running, so the first process alone prepares it.

```php
$cache = GenericDockerContainer::from(image: 'redis:8-alpine')->withName(name: 'orders-cache');
$cache->runIfNotExists()->wasReused(); # false
$cache->runIfNotExists()->wasReused(); # true
```

### ExecutionCompleted

The result of a command.

#### ExecutionCompleted::output

Returns what the command wrote, with the line break at the end of it. When it failed, it is its error output, or its
normal output when it wrote no error.

```php
$redis->executeAfterStarted(commands: ['redis-cli', 'set', 'currency', 'BRL'])->output(); # OK
$redis->executeAfterStarted(commands: ['ls', '/invoices'])->output(); # ls: /invoices: No such file or directory
```

#### ExecutionCompleted::isSuccessful

Tells whether the command succeeded.

```php
$redis->executeAfterStarted(commands: ['test', '-d', '/data'])->isSuccessful();     # true
$redis->executeAfterStarted(commands: ['test', '-d', '/invoices'])->isSuccessful(); # false
```

### Address

Tells where to connect. On the host you connect to `127.0.0.1` and to the mapped port. Inside Docker you connect to the
name of the container and to its own port. [Address::hostForConnection](#addresshostforconnection) and
[Ports::portForConnection](#portsportforconnection) choose for you.

#### Address::hostForConnection

Returns the host to connect to.

```php
$address = $redis->address();
$url = sprintf('redis://%s:%d', $address->hostForConnection(), $address->ports()->portForConnection());
```

#### Address::ports

Returns the [Ports](#ports).

```php
$redis->address()->ports()->exposedPorts(); # [6379]
```

#### Address::hostname

Returns the name inside Docker.

```php
$redis->address()->hostname() === $redis->name(); # true
```

#### Address::ip

Returns the IP inside Docker.

```php
$redis->address()->ip(); # An IP of the network, such as 172.18.0.2.
```

### Ports

The ports of a container. When there is more than one, use [MappedPorts](#mappedports).

#### Ports::portForConnection

Returns the port to connect to, of the first port, or `null` when there is none.

```php
$redis->address()->ports()->portForConnection(); # 6379 inside Docker, such as 49154 on the host.
```

#### Ports::hostPorts

Returns all the mapped ports of the host.

```php
count($redis->address()->ports()->hostPorts()); # 1
```

#### Ports::firstHostPort

Returns the first mapped port of the host, or `null` when none is mapped.

```php
$port = $redis->address()->ports()->firstHostPort();
$port === $redis->mappedPorts()->hostPortOf(portOnContainer: 6379); # true
```

#### Ports::exposedPorts

Returns all the ports inside the container.

```php
$mySQL->address()->ports()->exposedPorts(); # [3306, 33060]
```

#### Ports::firstExposedPort

Returns the first port inside the container, or `null` when there is none.

```php
$mySQL->address()->ports()->firstExposedPort(); # 3306
```

### MappedPorts

Finds a port by the one inside the container. Use it when there is more than one.

#### MappedPorts::connectionPortOf

Returns the port to connect to, which goes with [Address::hostForConnection](#addresshostforconnection). On the host, it
is `null` when the port is not mapped.

```php
$redis->mappedPorts()->connectionPortOf(portOnContainer: 6379); # 6379 inside Docker, such as 49154 on the host.
```

#### MappedPorts::hostPortOf

Returns the port of the host, or `null` when the port is not mapped.

```php
$redis->mappedPorts()->hostPortOf(portOnContainer: 6379); # The port of the host, such as 49154.
```

### EnvironmentVariables

The environment variables of a started container.

#### EnvironmentVariables::valueBy

Returns the value of a variable, or an empty text when it is not set.

```php
$variables = $redis->environmentVariables();
$variables->valueBy(key: 'APP_ENV');          # testing
$variables->valueBy(key: 'APP_DEBUG') === ''; # true
```

### ContainerWaitForCondition

Waits after the start until a [ContainerCondition](#containercondition) holds. It is checked four times per second, for
30 seconds by default. It is a [ContainerWaitAfterStarted](#containerwaitafterstarted).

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

Raises `ContainerWaitTimeout` when the time ends. Raises `ContainerStoppedUnexpectedly`, with the last lines of its
logs, as soon as the container stops. When Docker removes the logs before they are read, the message tells you to use
[GenericDockerContainer::withoutAutoRemove](#genericdockercontainerwithoutautoremove).

#### ContainerWaitForCondition::untilSatisfied

Creates the wait for a condition.

```php
$wait = ContainerWaitForCondition::untilSatisfied(condition: HealthCheckPassing::ofImage());
```

#### ContainerWaitForCondition::withTimeout

Sets how long to wait.

```php
$wait = ContainerWaitForCondition::untilSatisfied(condition: HttpSuccessful::at(path: '/health', portOnContainer: 8080))
    ->withTimeout(timeout: Duration::fromMinutes(minutes: 2));
```

A Docker command that a condition runs receives only the time that is left, one second at least. One that hangs is given
up, and may go on inside the container. The limit is also for a container that the condition starts, with the download
of its image.

### ContainerWaitForDependency

Waits until another container is ready, which a [ContainerReady](#containerready) tells. It is checked four times per
second, for 30 seconds by default. It is a [ContainerWaitBeforeStarted](#containerwaitbeforestarted) and a
[ContainerWaitAfterStarted](#containerwaitafterstarted).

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

Raises `ContainerWaitTimeout` when the time ends.

#### ContainerWaitForDependency::untilReady

Creates the wait for a dependency.

```php
$wait = ContainerWaitForDependency::untilReady(condition: MySQLReady::from(container: $mySQL));
```

#### ContainerWaitForDependency::withTimeout

Sets how long to wait, by the rules of [ContainerWaitForCondition::withTimeout](#containerwaitforconditionwithtimeout).

```php
$wait = ContainerWaitForDependency::untilReady(condition: MySQLReady::from(container: $mySQL))
    ->withTimeout(timeout: Duration::fromSeconds(seconds: 90));
```

### ContainerWaitForTime

A fixed pause, when nothing tells that the container is ready. It is a
[ContainerWaitBeforeStarted](#containerwaitbeforestarted) and a [ContainerWaitAfterStarted](#containerwaitafterstarted).

#### ContainerWaitForTime::forDuration

Creates the pause.

```php
$pause = ContainerWaitForTime::forDuration(duration: Duration::fromSeconds(seconds: 3));
$definition = $definition->withWaitAfterStarted(wait: $pause);
```

### ContainerWaitAfterStarted

The interface of a wait for [GenericDockerContainer::withWaitAfterStarted](#genericdockercontainerwithwaitafterstarted).
Implement it for one of your own.

#### ContainerWaitAfterStarted::waitAfter

Returns when the wait is over. It receives the [ContainerStarted](#containerstarted). The library calls it.

```php
$wait = ContainerWaitForCondition::untilSatisfied(condition: ContainerRunning::create());
$wait->waitAfter(containerStarted: $redis);
```

In [ContainerWaitForCondition](#containerwaitforcondition), a call of your own raises `ContainerNotInspectable` when the
container is not an [InspectableContainer](#inspectablecontainer).

### ContainerWaitBeforeStarted

The interface of a wait for [GenericDockerContainer::withWaitBeforeRun](#genericdockercontainerwithwaitbeforerun).
Implement it for one of your own.

#### ContainerWaitBeforeStarted::waitBefore

Returns when the wait is over. The library calls it.

```php
ContainerWaitForTime::forDuration(duration: Duration::fromSeconds(seconds: 1))->waitBefore();
```

### CommandSuccessful

A [ContainerCondition](#containercondition) that holds when a command succeeds inside the container.

#### CommandSuccessful::running

Creates the condition from the command.

```php
CommandSuccessful::running(commands: ['redis-cli', 'ping']);
```

### PortListening

A [ContainerCondition](#containercondition) that holds when a port accepts connections. It connects from PHP, so set a
[network](#genericdockercontainerwithnetwork) when PHP runs in a container. On the host, a check raises `PortNotMapped`
when the port is not [mapped](#genericdockercontainerwithportmapping).

#### PortListening::on

Creates the condition from a port of the container.

```php
PortListening::on(portOnContainer: 6379);
```

### HttpSuccessful

A [ContainerCondition](#containercondition) that holds when a GET request is answered with a 2xx. It uses plain HTTP and
follows no redirect. It connects from PHP, with the needs and the `PortNotMapped` of [PortListening](#portlistening).

#### HttpSuccessful::at

Creates the condition from a path and a port of the container.

```php
HttpSuccessful::at(path: '/', portOnContainer: 80);
```

### LogMessageWritten

A [ContainerCondition](#containercondition) on the [logs](#inspectablecontainerlogs) of the container.

#### LogMessageWritten::containing

Creates the condition that holds when the logs contain a text, in the same letter case.

```php
LogMessageWritten::containing(message: 'Ready');
```

#### LogMessageWritten::matching

Creates the condition that holds when the logs match a regular expression.

```php
LogMessageWritten::matching(pattern: '/ready/i');
```

A check raises `LogPatternInvalid` when the pattern is not a valid regular expression.

### HealthCheckPassing

A [ContainerCondition](#containercondition) that holds when the health check of the image passes. It never holds for an
image without one.

#### HealthCheckPassing::ofImage

Creates the condition.

```php
HealthCheckPassing::ofImage();
```

### ContainerRunning

A [ContainerCondition](#containercondition) that holds when the container is up in two readings, 250 ms apart. It suits
a container that has no better sign.

#### ContainerRunning::create

Creates the condition.

```php
ContainerRunning::create();
```

### ContainerCondition

The interface of a condition on a started container. Implement it when none of the conditions above fits.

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

#### ContainerCondition::isSatisfiedBy

Returns whether the condition holds now. It receives the started container as an
[InspectableContainer](#inspectablecontainer). A `DockerCommandExecutionFailed` that it raises counts as not yet.

```php
new FileExists(path: '/etc/hostname')->isSatisfiedBy(container: $redis);      # true
new FileExists(path: '/data/invoices.csv')->isSatisfiedBy(container: $redis); # false
```

### MySQLReady

A [ContainerReady](#containerready) that holds when the MySQL server of a started container answers. It is in
`TinyBlocks\DockerContainer\Waits\Conditions\MySQL`. [MySQLDockerContainer](#mysqldockercontainer) already does this by
itself.

#### MySQLReady::from

Creates the condition from a [ContainerStarted](#containerstarted).

```php
MySQLReady::from(container: $mySQL)->isReady(); # true
```

### ContainerReady

The interface of the readiness of a dependency, for [ContainerWaitForDependency](#containerwaitfordependency). Implement
it for a dependency that is not MySQL.

#### ContainerReady::isReady

Returns whether the dependency is ready now.

```php
MySQLReady::from(container: $redis)->isReady(); # false
```

### MySQLDockerContainer

The definition of a MySQL container. It returns only when MySQL accepts connections and the database exists, both in
`run` and in `runIfNotExists`. The root password is required.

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
$address = $mySQL->address();
$connection = new PDO(
    sprintf($template, $address->hostForConnection(), $address->ports()->portForConnection()),
    'root',
    'root'
);

$connection->query('SELECT DATABASE()')->fetchColumn(); # orders
```

The methods that [GenericDockerContainer](#genericdockercontainer) also has work in the same way. There is no
`withTmpfsMount`, `withImageUser`, `withReadiness`, `withWaitAfterStarted`, nor `runToCompletion`.

#### MySQLDockerContainer::from

Creates the definition from an image of MySQL. It also accepts a [DockerClient](#dockerclient).

```php
$database = MySQLDockerContainer::from(image: 'mysql:8.4');
```

Raises `ImageNameEmpty` when the name is empty.

#### MySQLDockerContainer::withDatabase

Sets the database to create. Its name stays readable in
[ContainerStarted::environmentVariables](#containerstartedenvironmentvariables), as `MYSQL_DATABASE`.

```php
$database = $database->withDatabase(database: 'orders');
```

#### MySQLDockerContainer::withRootPassword

Sets the password of `root`. It is required. It stays readable as `MYSQL_ROOT_PASSWORD`.

```php
$database = $database->withRootPassword(rootPassword: 'root');
```

#### MySQLDockerContainer::withUsername

Sets another user with access to the database. Set its password too. It stays readable as `MYSQL_USER`.

```php
$database = $database->withUsername(user: 'app')->withPassword(password: 'secret');
```

#### MySQLDockerContainer::withPassword

Sets the password of the user of [MySQLDockerContainer::withUsername](#mysqldockercontainerwithusername). It stays
readable as `MYSQL_PASSWORD`.

```php
$database = $database->withUsername(user: 'reports')->withPassword(password: 'read-only');
```

#### MySQLDockerContainer::withGrantedHosts

Adds hosts for `root`. Without a list, they are `%` and `172.%`.

```php
$database = $database->withGrantedHosts(hosts: ['172.%']);
```

It closes nothing, since the image accepts `root` from any host. To restrict `root` to the hosts of the list, also set
the variable `MYSQL_ROOT_HOST` to `localhost`.

#### MySQLDockerContainer::withTimezone

Sets the time zone.

```php
$database = $database->withTimezone(timezone: 'America/Sao_Paulo');
```

#### MySQLDockerContainer::withoutTimezoneNames

Starts without loading the names of the time zones, which takes a few seconds. Offsets and `withTimezone` still work.
**`CONVERT_TZ` with a name returns `NULL` without an error,** and `SET time_zone` with a name fails.

```php
$database = $database->withoutTimezoneNames();
```

#### MySQLDockerContainer::withEphemeralStorage

Keeps the data in memory and turns the binary log off. MySQL starts and writes faster, which suits tests. **The data is
lost when the container stops.**

```php
$database = $database->withEphemeralStorage();
```

#### MySQLDockerContainer::withReadinessTimeout

Sets how long to wait for connections, 60 seconds by default.

```php
$database = $database->withReadinessTimeout(timeout: Duration::fromMinutes(minutes: 2));
```

#### MySQLDockerContainer::withName

Sets the name, as [GenericDockerContainer::withName](#genericdockercontainerwithname) does.

```php
$database = $database->withName(name: sprintf('orders-database-%s', gethostname()));
```

#### MySQLDockerContainer::withNetwork

Sets the network, as [GenericDockerContainer::withNetwork](#genericdockercontainerwithnetwork) does.

```php
$database = $database->withNetwork(name: 'orders');
```

#### MySQLDockerContainer::withPortMapping

Maps a port, as [GenericDockerContainer::withPortMapping](#genericdockercontainerwithportmapping) does. MySQL listens on
`3306`.

```php
$database = $database->withPortMapping(portOnHost: 13306, portOnContainer: 3306);
```

#### MySQLDockerContainer::withEnvironmentVariable

Sets an environment variable.

```php
$database = $database->withEnvironmentVariable(key: 'MYSQL_ROOT_HOST', value: 'localhost');
```

#### MySQLDockerContainer::copyToContainer

Copies a file or a directory, as [GenericDockerContainer::copyToContainer](#genericdockercontainercopytocontainer) does.
With [MySQLDockerContainer::withEphemeralStorage](#mysqldockercontainerwithephemeralstorage), the files copied into the
directory of the data are not seen.

```php
$directory = '/docker-entrypoint-initdb.d';
$database = $database->copyToContainer(pathOnHost: __DIR__ . '/seeds/.', pathOnContainer: $directory);
```

#### MySQLDockerContainer::withVolumeMapping

Mounts a directory of the host, as [GenericDockerContainer::withVolumeMapping](#genericdockercontainerwithvolumemapping)
does.

```php
$database = $database->withVolumeMapping(pathOnHost: '/srv/orders/mysql', pathOnContainer: '/etc/mysql/conf.d');
```

#### MySQLDockerContainer::withoutAutoRemove

Keeps the container after it stops, as
[GenericDockerContainer::withoutAutoRemove](#genericdockercontainerwithoutautoremove) does.

```php
$database = $database->withoutAutoRemove();
```

#### MySQLDockerContainer::withCreateOption

Passes any other option of `docker create`, as
[GenericDockerContainer::withCreateOption](#genericdockercontainerwithcreateoption) does.

```php
$database = $database->withCreateOption(name: 'memory', value: '768m');
```

#### MySQLDockerContainer::withPullTimeout

Limits the creation of the container, as
[GenericDockerContainer::withPullTimeout](#genericdockercontainerwithpulltimeout) does.

```php
$database = $database->withPullTimeout(timeout: Duration::fromMinutes(minutes: 15));
```

#### MySQLDockerContainer::withCommandTimeout

Limits the other Docker commands, as
[GenericDockerContainer::withCommandTimeout](#genericdockercontainerwithcommandtimeout) does.

```php
$database = $database->withCommandTimeout(timeout: Duration::fromMinutes(minutes: 10));
```

#### MySQLDockerContainer::withWaitBeforeRun

Waits before the container is created, as
[GenericDockerContainer::withWaitBeforeRun](#genericdockercontainerwithwaitbeforerun) does.

```php
$pause = ContainerWaitForTime::forDuration(duration: Duration::fromSeconds(seconds: 1));
$database = $database->withWaitBeforeRun(wait: $pause);
```

#### MySQLDockerContainer::run

Starts a new container, as [GenericDockerContainer::run](#genericdockercontainerrun) does. The result is also a
[MySQLContainerStarted](#mysqlcontainerstarted). `commands` receives arguments of the server.

```php
$mySQL = $database->run(commands: ['--max-connections=500']);
$query = ['mysql', '-uroot', '-proot', '-Ne', 'SELECT @@max_connections'];
$mySQL->executeAfterStarted(commands: $query)->output(); # 500
```

Raises `ContainerStoppedUnexpectedly` when MySQL stops while it starts, as it does without a root password, and
`ContainerWaitTimeout` when the time to be ready ends.

#### MySQLDockerContainer::runIfNotExists

Reuses the running container of the same name, or starts it, as
[GenericDockerContainer::runIfNotExists](#genericdockercontainerrunifnotexists) does. A reused container is waited for
too, and receives the database of the definition when it does not have it. The result is also a
[MySQLContainerStarted](#mysqlcontainerstarted). `commands` receives arguments of the server.

```php
$mySQL = $database->withName(name: 'orders-database')->runIfNotExists();
$mySQL->jdbcUrl(options: []); # jdbc:mysql://orders-database:3306/orders
```

Raises the exceptions of [MySQLDockerContainer::run](#mysqldockercontainerrun), and `ContainerNotReusable` when the
container of that name is stopped or paused.

### MySQLContainerStarted

A started MySQL container, in `TinyBlocks\DockerContainer\MySQL`. It extends [ContainerStarted](#containerstarted).

#### MySQLContainerStarted::jdbcUrl

Returns the URL for a JDBC client in the same Docker network. Pass `options` to replace the default ones.

```php
$url = $mySQL->jdbcUrl(options: ['useSSL' => 'false']);
# jdbc:mysql://<name of the container>:3306/orders?useSSL=false
```

### FlywayDockerContainer

Applies the SQL migrations of a directory. Each command runs Flyway once in a new container, blocks until it exits, and
returns its output as an [ExecutionCompleted](#executioncompleted).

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
when Flyway does not exit in time. When it starts the MySQL of
[FlywayDockerContainer::withSource](#flywaydockercontainerwithsource), it can also raise the exceptions of
[MySQLDockerContainer::runIfNotExists](#mysqldockercontainerrunifnotexists).

#### FlywayDockerContainer::from

Creates the definition from an image of Flyway. It also accepts a [DockerClient](#dockerclient).

```php
$flyway = FlywayDockerContainer::from(image: 'flyway/flyway:13.9.0-alpine');
```

Raises `ImageNameEmpty` when the name is empty.

#### FlywayDockerContainer::withSource

Tells the MySQL to migrate. It starts nothing. The first command starts that container with
[MySQLDockerContainer::runIfNotExists](#mysqldockercontainerrunifnotexists), so call the same on the definition to get
it for your tests. Flyway connects to its database as `root`, and both must be on the same network.

```php
$database = $mySQL->runIfNotExists();
$database->wasReused(); # true
```

For a database that this library does not start, leave `withSource` out. Set `FLYWAY_URL` with
[FlywayDockerContainer::withEnvironmentVariable](#flywaydockercontainerwithenvironmentvariable), and the user with
[FlywayDockerContainer::withCredentials](#flywaydockercontainerwithcredentials).

#### FlywayDockerContainer::withMigrations

Tells the directory of the migrations. They are copied into the container, as
[GenericDockerContainer::copyToContainer](#genericdockercontainercopytocontainer) does, so the path is one that PHP can
read. Another call adds a directory to the first.

```php
$flyway = $flyway->withMigrations(pathOnHost: __DIR__ . '/migrations');
```

#### FlywayDockerContainer::withNetwork

Sets the network, as [GenericDockerContainer::withNetwork](#genericdockercontainerwithnetwork) does.

```php
$flyway = $flyway->withNetwork(name: 'orders');
```

#### FlywayDockerContainer::withSchema

Sets the schema. With `withSource`, it is the database of the MySQL when omitted.

```php
$flyway = $flyway->withSchema(schema: 'orders');
```

#### FlywayDockerContainer::withTable

Sets the history table. With `withSource`, it is `schema_history` when omitted.

```php
$flyway = $flyway->withTable(table: 'orders_history');
```

#### FlywayDockerContainer::withCredentials

Sets the user and the password. With `withSource`, they are the ones of `root` when omitted.

```php
$flyway = $flyway->withCredentials(password: 'secret', username: 'app');
```

#### FlywayDockerContainer::withTimeout

Sets how long a command may take, 120 seconds by default.

```php
$flyway = $flyway->withTimeout(timeout: Duration::fromMinutes(minutes: 5));
```

#### FlywayDockerContainer::withConnectRetries

Sets how many times to try to connect again. The default is the one of Flyway. It waits one second before the first
retry, and doubles the wait before each of the next ones, up to 120 seconds.

```php
$flyway = $flyway->withConnectRetries(retries: 10);
```

#### FlywayDockerContainer::withMigrationNamingValidation

Makes a badly named file an error. By default, Flyway ignores it.

```php
$flyway = $flyway->withMigrationNamingValidation();
```

#### FlywayDockerContainer::withEnvironmentVariable

Sets any other `FLYWAY_*` setting, or the `JAVA_ARGS`.

```php
$flyway = $flyway->withEnvironmentVariable(key: 'FLYWAY_OUT_OF_ORDER', value: 'true');
```

#### FlywayDockerContainer::withPullTimeout

Limits the creation of the container, as
[GenericDockerContainer::withPullTimeout](#genericdockercontainerwithpulltimeout) does.

```php
$flyway = $flyway->withPullTimeout(timeout: Duration::fromMinutes(minutes: 15));
```

#### FlywayDockerContainer::withCommandTimeout

Limits the other Docker commands, as
[GenericDockerContainer::withCommandTimeout](#genericdockercontainerwithcommandtimeout) does. The time of Flyway itself
is the one of [FlywayDockerContainer::withTimeout](#flywaydockercontainerwithtimeout).

```php
$flyway = $flyway->withCommandTimeout(timeout: Duration::fromMinutes(minutes: 2));
```

#### FlywayDockerContainer::onlyWhenEnabled

Runs the commands only while an environment variable is `1`, so one process of a parallel run migrates. It returns a
[FlywayContainerGated](#flywaycontainergated).

```php
$flyway->onlyWhenEnabled(variable: 'RUN_MIGRATIONS')->cleanAndMigrate(); # null
```

#### FlywayDockerContainer::migrate

Applies the pending migrations.

```php
$flyway->migrate()->isSuccessful(); # true
```

#### FlywayDockerContainer::validate

Compares the applied migrations with the files, and fails if one changed.

```php
$flyway->validate()->isSuccessful(); # true
```

#### FlywayDockerContainer::repair

Repairs the history table, as after a migration that failed.

```php
str_contains($flyway->repair()->output(), 'No failed migration detected'); # true
```

#### FlywayDockerContainer::cleanAndMigrate

**Drops everything in the schema,** then applies all the migrations.

```php
$output = $flyway->cleanAndMigrate()->output();
str_contains($output, 'Successfully applied 1 migration'); # true
```

#### FlywayDockerContainer::cleanAndMigrateSchemas

**Drops everything in several schemas,** then applies all the migrations to each one. Each has its own history table.
The first that fails stops the others. The timeout counts per schema.

With [FlywayDockerContainer::withSource](#flywaydockercontainerwithsource) and
[FlywayDockerContainer::withMigrations](#flywaydockercontainerwithmigrations), Flyway migrates the first schema and
MySQL copies it to the others, which is much faster. Flyway migrates each one when the result may depend on the schema:
a migration that is not SQL, that uses a `${flyway:...}` placeholder, `DATABASE()`, or `SCHEMA()`, a schema with another
collation, or a value of your own for `FLYWAY_URL`, `FLYWAY_LOCATIONS`, `FLYWAY_CREATE_SCHEMAS`, or
`FLYWAY_DEFAULT_SCHEMA`.

```php
$flyway->cleanAndMigrateSchemas(schemas: ['orders_0', 'orders_1'])->isSuccessful(); # true
```

Raises `SchemaListEmpty` when the list is empty.

### FlywayContainerGated

The commands of a [FlywayDockerContainer](#flywaydockercontainer) that run only while an environment variable is `1`. In
a process without it, every command returns `null` and starts nothing, not even MySQL. The variable is read on each
command, with `getenv`.

The commands do the same as in [FlywayDockerContainer](#flywaydockercontainer), and raise the same exceptions. The
[example of a test suite](#03-how-do-i-prepare-a-test-suite) uses it.

#### FlywayContainerGated::from

Creates it from a definition and the name of the variable, as
[FlywayDockerContainer::onlyWhenEnabled](#flywaydockercontaineronlywhenenabled) does.

```php
FlywayContainerGated::from(flyway: $flyway, variable: 'RUN_MIGRATIONS')->migrate(); # null
```

#### FlywayContainerGated::migrate

Runs [FlywayDockerContainer::migrate](#flywaydockercontainermigrate), or returns `null`.

```php
putenv('RUN_MIGRATIONS=1');
$flyway->onlyWhenEnabled(variable: 'RUN_MIGRATIONS')->migrate()?->isSuccessful(); # true
```

#### FlywayContainerGated::validate

Runs [FlywayDockerContainer::validate](#flywaydockercontainervalidate), or returns `null`.

```php
putenv('RUN_MIGRATIONS=0');
$flyway->onlyWhenEnabled(variable: 'RUN_MIGRATIONS')->validate(); # null
```

#### FlywayContainerGated::repair

Runs [FlywayDockerContainer::repair](#flywaydockercontainerrepair), or returns `null`.

```php
putenv('RUN_MIGRATIONS=true');
$flyway->onlyWhenEnabled(variable: 'RUN_MIGRATIONS')->repair(); # null
```

#### FlywayContainerGated::cleanAndMigrate

Runs [FlywayDockerContainer::cleanAndMigrate](#flywaydockercontainercleanandmigrate), or returns `null`.

```php
putenv('RUN_MIGRATIONS');
$flyway->onlyWhenEnabled(variable: 'RUN_MIGRATIONS')->cleanAndMigrate(); # null
```

#### FlywayContainerGated::cleanAndMigrateSchemas

Runs [FlywayDockerContainer::cleanAndMigrateSchemas](#flywaydockercontainercleanandmigrateschemas), or returns `null`.

```php
$gated = $flyway->onlyWhenEnabled(variable: 'RUN_MIGRATIONS');
$gated->cleanAndMigrateSchemas(schemas: ['orders_0', 'orders_1']); # null
```

### DockerClient

The interface of what runs the Docker commands. Every `from` of a definition accepts one as `client`. The default one
calls the `docker` executable. Write another to use a different engine, or to test your code without Docker.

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

    public function output(): string
    {
        return $this->output;
    }

    public function isSuccessful(): bool
    {
        return true;
    }
}

final class FakeDockerClient implements DockerClient
{
    private(set) array $received = [];

    public function execute(DockerCommand $command): ExecutionCompleted
    {
        $this->received[] = $command;

        return new Answer(output: '');
    }

    public function executeWithTimeout(DockerCommandWithTimeout $command): ExecutionCompleted
    {
        $this->received[] = $command;

        # The creation answers with the ID of the container, of 12 characters or more.
        return new Answer(output: $command->toArguments()[1] === 'create' ? '3f4e5d6c7b8a' : 'done');
    }
}

$client = new FakeDockerClient();
$execution = GenericDockerContainer::from(image: 'alpine:3.24', client: $client)
    ->runToCompletion(timeout: Duration::fromSeconds(seconds: 60));

$execution->output(); # done

# The command that created the container.
$isCreation = static fn(DockerCommand $command): bool => $command->toArguments()[1] === 'create';
$created = array_find($client->received, $isCreation);
```

The next examples use this `$client` and this `$created`.

The library raises `ContainerIdEmpty` when the answer to the creation is empty, and `ContainerIdTooShort` when it has
less than 12 characters.

#### DockerClient::execute

Runs a [DockerCommand](#dockercommand) without a timeout of its own, and returns its
[ExecutionCompleted](#executioncompleted). With
[GenericDockerContainer::withCommandTimeout](#genericdockercontainerwithcommandtimeout), or in the check of a wait, such
a command comes through [DockerClient::executeWithTimeout](#dockerclientexecutewithtimeout) instead.

```php
$client->execute(command: $created)->isSuccessful(); # true
```

#### DockerClient::executeWithTimeout

Runs a [DockerCommandWithTimeout](#dockercommandwithtimeout) within its timeout, and returns its
[ExecutionCompleted](#executioncompleted).

```php
$client->executeWithTimeout(command: $created)->output(); # 3f4e5d6c7b8a
```

### DockerCommand

A command that a [DockerClient](#dockerclient) receives.

#### DockerCommand::toArguments

Returns the command line as a list. The first element is the executable.

```php
$created->toArguments()[1];                             # create
in_array('alpine:3.24', $created->toArguments(), true); # true
```

### DockerCommandWithTimeout

A [DockerCommand](#dockercommand) with a timeout of its own.

#### DockerCommandWithTimeout::timeout

Returns the time that the command may take.

```php
$created->timeout()->toSeconds(); # 300
```

## FAQ

### 01. When should I use run, and when runIfNotExists?

|                       | `run`                                        | `runIfNotExists`                     |
|-----------------------|----------------------------------------------|--------------------------------------|
| Belongs to            | The process that called it.                  | All the processes that use the name. |
| The process can       | Remove it with `remove` or `stopOnShutdown`. | Ask `wasReused`.                     |
| With an existing name | Fails, since the name is taken.              | Returns the running container.       |
| Type to declare       | `DisposableContainer`                        | `SharedContainer`                    |

Use `run` for a container of one test or one process. Use `runIfNotExists` for one that is slow to start and that
parallel processes share, such as a database. What both return is also an [InspectableContainer](#inspectablecontainer),
and the MySQL one is a [MySQLContainerStarted](#mysqlcontainerstarted).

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

### 03. How do I prepare a test suite?

This is a PHPUnit bootstrap for a suite that runs in a container, with several PHP processes. Only the process with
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

## License

**Docker Container** is licensed under [MIT](LICENSE).

## Contributing

Please follow the [contributing guidelines](https://github.com/tiny-blocks/.github/blob/main/CONTRIBUTING.md) to
contribute to the project.
