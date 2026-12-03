<?php

declare(strict_types=1);

namespace TraceXact\Config;

/**
 * This holds where MySQL is and which account the API uses.
 */
final readonly class DatabaseSettings
{
    public function __construct(
        public string $host,
        public int $port,
        public string $name,
        public string $user,
        public string $password,
    ) {}

    public static function fromEnvironment(): self
    {
        $port = Environment::optional('DB_PORT', '3306');

        if (preg_match('/^[0-9]{1,5}$/', $port) !== 1) {
            throw new ConfigError('DB_PORT must be a port number.');
        }

        return new self(
            Environment::required('DB_HOST'),
            (int) $port,
            Environment::required('DB_NAME'),
            Environment::required('DB_USER'),
            Environment::required('DB_PASSWORD'),
        );
    }
}
