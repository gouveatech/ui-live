<?php

declare(strict_types=1);

namespace GouveaTech\UiLive\Tests\Support;

use GouveaTech\Security\Clock\ClockInterface;

/** A clock the test moves by hand. */
final class FixedClock implements ClockInterface
{
    public function __construct(public int $time = 1_800_000_000)
    {
    }

    public function now(): int
    {
        return $this->time;
    }

    public function advance(int $seconds): void
    {
        $this->time += $seconds;
    }
}
