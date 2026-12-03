<?php

declare(strict_types=1);

namespace TraceXact\Accounts;

use RuntimeException;

/**
 * Another account already uses this email.
 */
final class EmailTaken extends RuntimeException {}
