<?php

declare(strict_types=1);

namespace TraceXact\Payments;

use TraceXact\Services\OrderStatus;

/**
 * This class holds what a provider's event says about one session.
 */
final readonly class PaymentEvent
{
    public function __construct(
        public string $id,
        public string $sessionId,
        public OrderStatus $status,
        public int $amountCents,
        public string $currency,
    ) {}
}
