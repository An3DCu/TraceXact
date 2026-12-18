<?php

declare(strict_types=1);

namespace TraceXact\Data;

use RuntimeException;

/**
 * This exception means a migration stopped partway. MySQL may have kept the statements before
 * the one that failed.
 */
final class MigrationFailed extends RuntimeException {}
