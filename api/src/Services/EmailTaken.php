<?php

declare(strict_types=1);

namespace TraceXact\Services;

use RuntimeException;

/**
 * This exception means another account already uses this email.
 */
final class EmailTaken extends RuntimeException {}
