<?php

declare(strict_types=1);

namespace TraceXact\Payments;

use RuntimeException;

/**
 * This exception means an event wasn't signed with the provider's secret or is too old. It never
 * carries the event.
 */
final class BadSignature extends RuntimeException {}
