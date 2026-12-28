<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers\Definitions;

use TinyBlocks\DockerContainer\Internal\Containers\ContainerId;

final readonly class CopyInstruction
{
    private function __construct(public string $pathOnHost, public string $pathOnContainer)
    {
    }

    public static function from(string $pathOnHost, string $pathOnContainer): CopyInstruction
    {
        return new CopyInstruction(pathOnHost: $pathOnHost, pathOnContainer: $pathOnContainer);
    }

    public function toCopyArguments(ContainerId $id): array
    {
        clearstatcache(true, $this->pathOnHost);
        $linked = is_link($this->pathOnHost) ? realpath($this->pathOnHost) : false;
        $isNamedByLink = $linked !== false && is_file($linked) && str_ends_with($this->pathOnContainer, '/');
        $template = '%s:%s%s';

        return [
            $linked === false ? $this->pathOnHost : $linked,
            sprintf(
                $template,
                $id->value,
                $this->pathOnContainer,
                $isNamedByLink ? basename($this->pathOnHost) : ''
            )
        ];
    }
}
