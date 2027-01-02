<?php

declare(strict_types=1);

namespace TraceXact\Data;

use DateTimeImmutable;
use TraceXact\Services\EndedBy;
use TraceXact\Services\OrderStatus;
use TraceXact\Services\OrderStep;

/**
 * This class holds what the staff's lists show of one order.
 */
final readonly class StaffOrderRow
{
    /**
     * @param string $id It holds 16 bytes.
     * @param string $customer It's the account's name.
     */
    public function __construct(
        public string $id,
        public string $customer,
        public OrderStatus $status,
        public ?OrderStep $step,
        public ?EndedBy $endedBy,
        public DateTimeImmutable $createdAt,
        public int $totalCents,
    ) {}
}
