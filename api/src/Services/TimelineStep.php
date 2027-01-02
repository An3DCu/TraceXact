<?php

declare(strict_types=1);

namespace TraceXact\Services;

/**
 * Each case is a line an order's timeline can hold. The order_steps table holds the same words.
 */
enum TimelineStep: string
{
    case Ordered = 'ordered';
    case Paid = 'paid';
    case Declined = 'declined';
    case TimedOut = 'timed_out';
    case Replaced = 'replaced';
    case NoPage = 'no_page';
    case Making = 'making';
    case Sent = 'sent';
    case Delivered = 'delivered';
}
