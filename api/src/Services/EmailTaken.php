<?php

declare(strict_types=1);

namespace TraceXact\Services;

use RuntimeException;

/**
 * Another account already uses this email.
 */
final class EmailTaken extends RuntimeException {}
