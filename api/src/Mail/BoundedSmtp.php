<?php

declare(strict_types=1);

namespace TraceXact\Mail;

use PHPMailer\PHPMailer\SMTP;

/**
 * This class is PHPMailer's own connection with a limit on every wait. The library doubles one wait
 * and adds them all up. Here each wait keeps its limit and the whole mail has one too.
 */
final class BoundedSmtp extends SMTP
{
    private readonly float $end;

    private bool $hasHeard = false;

    private bool $wentSilent = false;

    public function __construct(
        private readonly int $waitSeconds,
        int $mailSeconds,
    ) {
        $this->end = microtime(true) + $mailSeconds;
    }

    /**
     * This method says whether the mail server answered every time.
     */
    public function gotEveryAnswer(): bool
    {
        return $this->hasHeard && !$this->wentSilent;
    }

    /**
     * The library calls this for each answer it waits for.
     */
    protected function get_lines(): string
    {
        $left = (int) ceil($this->end - microtime(true));

        if ($left <= 0) {
            $this->wentSilent = true;

            return '';
        }

        $this->Timeout = min($this->waitSeconds, $left);
        $this->Timelimit = $this->Timeout;
        $lines = parent::get_lines();
        $this->hasHeard = true;
        $this->wentSilent = $this->wentSilent || $lines === '';

        return $lines;
    }
}
