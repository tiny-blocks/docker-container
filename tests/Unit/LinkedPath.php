<?php

declare(strict_types=1);

namespace Test\TinyBlocks\DockerContainer\Unit;

use FilesystemIterator;

final class LinkedPath
{
    private static string $directory = '';

    private function __construct()
    {
    }

    public static function to(string $target): string
    {
        if (LinkedPath::$directory === '') {
            $template = '%s/linked-%s';
            LinkedPath::$directory = sprintf($template, realpath(sys_get_temp_dir()), bin2hex(random_bytes(8)));
            mkdir(LinkedPath::$directory);
        }

        $link = LinkedPath::path(name: 'current');
        exec(sprintf('ln -sfn %s %s', escapeshellarg(LinkedPath::path(name: $target)), escapeshellarg($link)));

        return $link;
    }

    public static function path(string $name): string
    {
        return sprintf('%s/%s', LinkedPath::$directory, $name);
    }

    public static function toFile(string $name): string
    {
        $link = LinkedPath::to(target: $name);
        touch(LinkedPath::path(name: $name));

        return $link;
    }

    public static function restore(): void
    {
        if (LinkedPath::$directory === '') {
            return;
        }

        foreach (new FilesystemIterator(LinkedPath::$directory) as $path) {
            $path = (string)$path;
            is_dir($path) && !is_link($path) ? rmdir($path) : unlink($path);
        }

        rmdir(LinkedPath::$directory);
        LinkedPath::$directory = '';
    }

    public static function toDirectory(string $name): string
    {
        $link = LinkedPath::to(target: $name);
        mkdir(LinkedPath::path(name: $name));

        return $link;
    }
}
