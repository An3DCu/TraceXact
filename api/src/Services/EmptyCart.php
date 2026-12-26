<?php

declare(strict_types=1);

namespace TraceXact\Services;

use RuntimeException;

/**
 * This exception means a cart has no line to check out.
 */
final class EmptyCart extends RuntimeException {}
