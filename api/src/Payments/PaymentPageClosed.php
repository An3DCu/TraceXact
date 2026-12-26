<?php

declare(strict_types=1);

namespace TraceXact\Payments;

use RuntimeException;

/**
 * This exception means the provider opened no payment page.
 */
final class PaymentPageClosed extends RuntimeException {}
