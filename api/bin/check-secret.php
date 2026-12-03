<?php

declare(strict_types=1);

// Stops the container before PHP-FPM starts when TOKEN_SECRET is missing or too short.

require __DIR__ . '/../vendor/autoload.php';

use TraceXact\Config\ConfigError;
use TraceXact\Security\SigningSecret;

try {
    SigningSecret::fromEnvironment();
} catch (ConfigError $e) {
    fwrite(STDERR, $e->getMessage() . " The API won't start.\n");
    exit(1);
}
