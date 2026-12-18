<?php

declare(strict_types=1);

namespace TraceXact\Config;

use RuntimeException;

/**
 * This exception means a setting is missing or wrong. The message names the setting and never
 * its value.
 */
final class ConfigError extends RuntimeException {}
