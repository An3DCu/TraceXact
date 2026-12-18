<?php

declare(strict_types=1);

// This script stops the container before PHP-FPM starts when TOKEN_SECRET or APP_ORIGIN is wrong.

require __DIR__ . '/../vendor/autoload.php';

use TraceXact\Config\ConfigError;
use TraceXact\Config\Settings;
use TraceXact\Security\SigningSecret;

try {
    SigningSecret::fromEnvironment();
    Settings::appOriginFromEnvironment();
} catch (ConfigError $e) {
    fwrite(STDERR, $e->getMessage() . " The API won't start.\n");
    exit(1);
}
