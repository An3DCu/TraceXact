<?php

declare(strict_types=1);

namespace TraceXact\Mail;

/**
 * This interface sends one mail. Tests pass one that keeps the mails.
 */
interface Mailer
{
    /**
     * @throws MailFailed
     */
    public function send(Message $message): void;
}
