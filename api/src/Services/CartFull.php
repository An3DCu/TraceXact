<?php

declare(strict_types=1);

namespace TraceXact\Services;

use RuntimeException;

/**
 * This exception means a cart has no room for another line.
 */
final class CartFull extends RuntimeException {}
