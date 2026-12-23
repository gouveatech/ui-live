<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Demo;

use LogicException;
use Psr\Container\ContainerInterface;

/** The demo routes to closures only, so the controller resolver never needs a service container. */
final class NoContainer implements ContainerInterface
{
    public function get(string $id): mixed
    {
        throw new LogicException('The demo has no service container.');
    }

    public function has(string $id): bool
    {
        return false;
    }
}
