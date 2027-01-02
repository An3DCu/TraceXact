<?php

declare(strict_types=1);

namespace TraceXact\Config;

/**
 * This class holds the mail server and the sender of the shop's mail.
 */
final readonly class MailSettings
{
    public function __construct(
        public string $host,
        public int $port,
        public string $from,
    ) {}

    public static function fromEnvironment(): self
    {
        $host = Environment::required('MAIL_HOST');
        $port = Environment::required('MAIL_PORT');
        $from = Environment::required('MAIL_FROM');

        if (preg_match('/^[0-9]{1,5}$/D', $port) !== 1 || (int) $port < 1 || (int) $port > 65_535) {
            throw new ConfigError('MAIL_PORT must be a port number.');
        }

        if (filter_var($from, FILTER_VALIDATE_EMAIL) === false) {
            throw new ConfigError('MAIL_FROM must be an email.');
        }

        return new self($host, (int) $port, $from);
    }

    /**
     * This method returns the sender's part after the @.
     */
    public function domain(): string
    {
        return substr($this->from, (int) strrpos($this->from, '@') + 1);
    }
}
