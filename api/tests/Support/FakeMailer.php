<?php

declare(strict_types=1);

namespace TraceXact\Tests\Support;

use Closure;
use Throwable;
use TraceXact\Mail\Mailer;
use TraceXact\Mail\Message;

/**
 * This mailer keeps each mail. With a failure set it throws that and keeps nothing.
 */
final class FakeMailer implements Mailer
{
    /** @var list<Message> */
    public array $sent = [];

    public ?Throwable $failure = null;

    /** @var ?Closure(Message): void It runs before a mail is kept. */
    public ?Closure $before = null;

    public function send(Message $message): void
    {
        if ($this->before !== null) {
            ($this->before)($message);
        }

        if ($this->failure !== null) {
            throw $this->failure;
        }

        $this->sent[] = $message;
    }
}
