<?php

declare(strict_types=1);

namespace TraceXact\Services;

use DateTimeImmutable;

/**
 * This class holds an order's own copy of its lines and amounts.
 */
final readonly class Order
{
    /**
     * @param string $id It holds 16 bytes.
     * @param string $userId It holds 16 bytes.
     * @param list<array{item_id: string, name: string, text: string, quantity: int, price_cents: int}> $lines
     * Each item_id holds 16 bytes.
     */
    public function __construct(
        public string $id,
        public string $userId,
        public OrderStatus $status,
        public array $lines,
        public int $deliveryCents,
        public int $totalCents,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $expiresAt,
        public string $provider,
        public ?string $sessionId = null,
        public ?OrderStep $step = null,
        public ?EndedBy $endedBy = null,
    ) {}
}
