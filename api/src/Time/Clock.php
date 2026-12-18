<?php

declare(strict_types=1);

namespace TraceXact\Time;

use DateTimeImmutable;

/**
 * This interface gives the time in UTC. Tests pass a clock they can move.
 */
interface Clock
{
    public function now(): DateTimeImmutable;
}
