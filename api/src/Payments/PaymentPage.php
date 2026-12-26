<?php

declare(strict_types=1);

namespace TraceXact\Payments;

/**
 * This class holds a new session's id and the address where the customer pays.
 */
final readonly class PaymentPage
{
    public function __construct(
        public string $sessionId,
        public string $url,
    ) {}
}
