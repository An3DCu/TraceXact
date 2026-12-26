<?php

declare(strict_types=1);

namespace TraceXact\Services;

use RuntimeException;

/**
 * This exception means a payment can't go through any more. It was declined or ran out or a newer
 * checkout took its place.
 */
final class PaymentOver extends RuntimeException {}
