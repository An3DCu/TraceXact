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
        public string $appOrigin,
        public PaymentSettings $payments,
    ) {}

    public static function fromEnvironment(): self
    {
        return new self(
            DatabaseSettings::fromEnvironment(),
            SigningSecret::fromEnvironment(),
            Environment::optional('APP_DEBUG', '0') === '1',
            self::appOriginFromEnvironment(),
            PaymentSettings::fromEnvironment(),
        );
    }

    /**
     * This method reads the shop's own address. It's a scheme and a host with no path.
     */
    public static function appOriginFromEnvironment(): string
    {
        $origin = Environment::required('APP_ORIGIN');

        if (preg_match('#^https?://[^/\s]+$#', $origin) !== 1) {
            throw new ConfigError('APP_ORIGIN must be a scheme and a host. An example is http://localhost:8080.');
        }

        return $origin;
    }

    /**
     * Cookies only travel over HTTPS when the shop's own address is HTTPS.
     */
    public function secureCookies(): bool
    {
        return str_starts_with($this->appOrigin, 'https://');
    }
}
