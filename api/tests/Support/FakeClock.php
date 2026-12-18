<?php

declare(strict_types=1);

namespace TraceXact\Tests\Support;

use DateTimeImmutable;
use DateTimeZone;
use TraceXact\Time\Clock;

/**
 * This class is a clock that only moves when a test moves it.
 */
final class FakeClock implements Clock
{
    private DateTimeImmutable $now;

    public function __construct(string $start = '2030-01-01 12:00:00.000')
    {
        $this->now = new DateTimeImmutable($start, new DateTimeZone('UTC'));
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function advance(float $seconds): void
    {
        $milliseconds = (int) round($seconds * 1000);
        $this->now = $this->now->modify(sprintf('%+d milliseconds', $milliseconds));
    }
}
