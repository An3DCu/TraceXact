<?php

declare(strict_types=1);

namespace TraceXact\Config;

use TraceXact\Security\SigningSecret;

/**
 * This holds every setting the API reads on a request.
 */
final readonly class Settings
{
    public function __construct(
        public DatabaseSettings $database,
        public SigningSecret $secret,
        public bool $debug,
    ) {}

    public static function fromEnvironment(): self
    {
        return new self(
            DatabaseSettings::fromEnvironment(),
            SigningSecret::fromEnvironment(),
            Environment::optional('APP_DEBUG', '0') === '1',
        );
    }
}
