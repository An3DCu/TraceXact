<?php

declare(strict_types=1);

namespace TraceXact\Services;

use RuntimeException;
use Throwable;

/**
 * This exception means a cart line names an item the catalog doesn't hold.
 */
final class UnknownItem extends RuntimeException
{
    /**
     * @param int $place It's the line's place among the lines that were sent. The first is 0.
     */
    public function __construct(public readonly int $place, ?Throwable $previous = null)
    {
        parent::__construct('The catalog has no such item.', 0, $previous);
    }
}
