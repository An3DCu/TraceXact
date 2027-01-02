<?php

declare(strict_types=1);

namespace TraceXact\Mail;

use SensitiveParameter;

/**
 * This class holds one mail in plain text.
 */
final readonly class Message
{
    public function __construct(
        #[SensitiveParameter]
        public string $to,
        public string $subject,
        #[SensitiveParameter]
        public string $text,
    ) {}
}
