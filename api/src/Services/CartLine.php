<?php

declare(strict_types=1);

namespace TraceXact\Services;

/**
 * This class holds the fields of one cart line after the rules have cleaned them up.
 */
final readonly class CartLine
{
    /**
     * @param string $itemId It holds 16 bytes.
     */
    public function __construct(
        public string $itemId,
        public string $text,
        public int $quantity,
    ) {}
}
