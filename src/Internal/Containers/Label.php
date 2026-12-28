<?php

declare(strict_types=1);

namespace TinyBlocks\DockerContainer\Internal\Containers;

enum Label: string
{
    case RUN = 'tiny-blocks.docker-container.run';
    case RUNNER = 'tiny-blocks.docker-container.runner';
    case MANAGED = 'tiny-blocks.docker-container';

    public function filter(): string
    {
        $template = 'label=%s';

        return sprintf($template, $this->toString());
    }

    public function toString(): string
    {
        $runner = HostEnvironment::containerHostname();
        $template = '%s=%s';
        $runTemplate = '%s-%d';
        $content = match ($this) {
            self::RUN     => sprintf($runTemplate, $runner, HostEnvironment::processId()),
            self::RUNNER  => $runner,
            self::MANAGED => 'true'
        };

        return sprintf($template, $this->value, $content);
    }
}
