<?php

declare(strict_types=1);

namespace TraceXact\Time;

use DateTimeImmutable;
use DateTimeZone;

/**
 * This is the server's own clock in UTC.
 */
final class SystemClock implements Clock
{
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
}
