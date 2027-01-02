<?php

declare(strict_types=1);

namespace TraceXact\Services;

use RuntimeException;

/**
 * This exception means an email can't bring anyone back to the staff.
 */
final class CantComeBack extends RuntimeException
{
    public function __construct(
        public readonly bool $isOnStaff,
    ) {
        parent::__construct();
    }
}
