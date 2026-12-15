<?php

declare(strict_types=1);

namespace TraceXact\Services;

use RuntimeException;

/**
 * Another record in the same list already holds this position.
 */
final class PositionTaken extends RuntimeException {}
