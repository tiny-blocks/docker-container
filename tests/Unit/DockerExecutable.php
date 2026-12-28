<?php

declare(strict_types=1);

namespace Test\TinyBlocks\DockerContainer\Unit;

final class DockerExecutable
{
    private const string TEMPLATE = "#!/bin/sh\necho \"\$1\" >> \"\$0.calls\"\n%s\n";

    private static string $path = '';

    private static string $directory = '';

    private function __construct()
    {
    }

    public static function calls(): array
    {
        return (array)file(sprintf('%s/docker.calls', DockerExecutable::$directory), FILE_IGNORE_NEW_LINES);
    }

    public static function restore(): void
    {
        if (DockerExecutable::$directory === '') {
            return;
        }

        putenv(sprintf('PATH=%s', DockerExecutable::$path));
        @unlink(sprintf('%s/docker.calls', DockerExecutable::$directory));
        @unlink(sprintf('%s/docker.follower', DockerExecutable::$directory));
        unlink(sprintf('%s/docker', DockerExecutable::$directory));
        rmdir(DockerExecutable::$directory);
        DockerExecutable::$directory = '';
    }

    public static function followsLogs(): bool
    {
        $template = 'kill -0 "$(cat %s/docker.follower)" 2>/dev/null';
        exec(sprintf($template, escapeshellarg(DockerExecutable::$directory)), $output, $exitCode);

        return $exitCode === 0;
    }

    public static function replaceWith(string $script): void
    {
        if (DockerExecutable::$directory === '') {
            DockerExecutable::$path = (string)getenv('PATH');
            DockerExecutable::$directory = sprintf('%s/docker-%s', sys_get_temp_dir(), bin2hex(random_bytes(8)));
            mkdir(DockerExecutable::$directory);
        }

        file_put_contents(sprintf('%s/docker', DockerExecutable::$directory), sprintf(self::TEMPLATE, $script));
        chmod(sprintf('%s/docker', DockerExecutable::$directory), 0o755);
        putenv(sprintf('PATH=%s:%s', DockerExecutable::$directory, DockerExecutable::$path));
    }
}
