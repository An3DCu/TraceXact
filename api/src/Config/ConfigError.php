<?php

declare(strict_types=1);

namespace TraceXact\Config;

use RuntimeException;

/**
 * A setting is missing or wrong. The message names the setting and never its value.
 */
final class ConfigError extends RuntimeException {}
