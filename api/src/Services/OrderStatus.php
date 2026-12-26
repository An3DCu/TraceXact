<?php

declare(strict_types=1);

namespace TraceXact\Services;

/**
 * Each case is a status an order can have. The orders table holds the same four words.
 */
enum OrderStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Failed = 'failed';
    case Expired = 'expired';

    /**
     * This method gives the status after an event. A paid order never changes again. A payment that
     * went through always counts. Anything else only settles a pending order.
     */
    public function after(self $event): self
    {
        if ($event === self::Paid || $this === self::Pending) {
            return $event;
        }

        return $this;
    }
}
