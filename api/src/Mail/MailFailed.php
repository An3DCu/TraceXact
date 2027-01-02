<?php

declare(strict_types=1);

namespace TraceXact\Mail;

use RuntimeException;

/**
 * This exception says why a mail didn't go out. Its line is safe for the log. It never holds the
 * library's own text. That text can name the customer's email.
 */
final class MailFailed extends RuntimeException
{
    public static function noAnswer(): self
    {
        return new self("The mail server didn't answer.");
    }

    public static function refused(): self
    {
        return new self('The mail server refused it.');
    }

    public static function badAddress(): self
    {
        return new self("The mail library can't write to this address.");
    }
}
