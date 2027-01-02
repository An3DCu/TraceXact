<?php

declare(strict_types=1);

namespace TraceXact\Services;

/**
 * Each case is a reason an order ended without a payment.
 */
enum EndedBy: string
{
    case Time = 'time';
    case NewerOrder = 'newer_order';
    case NoPage = 'no_page';

    public function line(): TimelineStep
    {
        return match ($this) {
            self::Time => TimelineStep::TimedOut,
            self::NewerOrder => TimelineStep::Replaced,
            self::NoPage => TimelineStep::NoPage,
        };
    }
}
