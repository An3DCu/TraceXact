<?php

declare(strict_types=1);

// This script stops the container before PHP-FPM starts when a secret, the
// shop's address, the payment provider, a mail setting or the rate limits' switch is wrong.

require __DIR__ . '/../vendor/autoload.php';

use TraceXact\Config\ConfigError;
use TraceXact\Config\MailSettings;
use TraceXact\Config\PaymentSettings;
use TraceXact\Config\Settings;
use TraceXact\Security\SigningSecret;

try {
    SigningSecret::fromEnvironment();
    Settings::appOriginFromEnvironment();
    PaymentSettings::fromEnvironment();
    MailSettings::fromEnvironment();
    Settings::rateLimitsFromEnvironment();
} catch (ConfigError $e) {
    fwrite(STDERR, $e->getMessage() . " The API won't start.\n");
    exit(1);
}
