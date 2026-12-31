<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers\Drivers\Flyway;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use TinyBlocks\Collection\Collection;

final readonly class Migrations
{
    private const string SQL = 'sql';
    private const string SCHEMA_READING = '/flyway:|\b(?:database|schema)\s*\(\s*\)/i';

    private function __construct(private string $pathOnHost)
    {
    }

    public static function at(string $pathOnHost): Migrations
    {
        return new Migrations(pathOnHost: $pathOnHost);
    }

    public static function none(): Migrations
    {
        return new Migrations(pathOnHost: '');
    }

    public function ignoreTheSchema(): bool
    {
        if (!is_dir($this->pathOnHost)) {
            return false;
        }

        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->pathOnHost, FilesystemIterator::SKIP_DOTS)
        );

        return !Collection::createLazyFrom(elements: $files)->hasAny(
            predicate: static fn(SplFileInfo $file): bool => $file->getExtension() !== self::SQL
                || preg_match(self::SCHEMA_READING, (string)file_get_contents($file->getPathname())) !== 0
        );
    }
}
