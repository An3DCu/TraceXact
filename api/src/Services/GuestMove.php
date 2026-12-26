<?php

declare(strict_types=1);

namespace TraceXact\Services;

/**
 * This class holds a guest's cart on its way into an account. The key names this one move.
 */
final readonly class GuestMove
{
    /**
     * @param string $key It holds 16 bytes.
     * @param list<CartLine> $lines
     */
    public function __construct(
        public string $key,
        public array $lines,
    ) {}
}
