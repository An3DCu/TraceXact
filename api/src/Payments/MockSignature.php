<?php

declare(strict_types=1);

namespace TraceXact\Payments;

use SensitiveParameter;
use TraceXact\Time\Clock;

/**
 * This class signs the mock provider's events and checks them. The signature covers the time and
 * the body.
 */
final readonly class MockSignature
{
    /** An event signed longer ago than this many seconds is refused. */
    public const TOLERANCE = 300;

    /**
     * @param string $secret It holds at least 32 bytes.
     */
    public function __construct(
        #[SensitiveParameter]
        private string $secret,
        private Clock $clock,
    ) {}

    public function sign(string $body): string
    {
        $time = $this->clock->now()->getTimestamp();

        return "t={$time},v1=" . $this->hash($time, $body);
    }

    /**
     * @throws BadSignature
     */
    public function check(string $body, string $signature): void
    {
        if (preg_match('/^t=([0-9]{1,12}),v1=([0-9a-f]{64})$/D', $signature, $match) !== 1) {
            throw new BadSignature("The signature's form is wrong.");
        }

        $time = (int) $match[1];

        if (!hash_equals($this->hash($time, $body), $match[2])) {
            throw new BadSignature("The signature doesn't fit the body.");
        }

        if (abs($this->clock->now()->getTimestamp() - $time) > self::TOLERANCE) {
            throw new BadSignature('The event is too old.');
        }
    }

    private function hash(int $time, string $body): string
    {
        return hash_hmac('sha256', "{$time}.{$body}", $this->secret);
    }
}
