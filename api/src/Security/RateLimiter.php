<?php

declare(strict_types=1);

namespace TraceXact\Security;

use Closure;
use PDOException;
use TraceXact\Data\Connection;
use TraceXact\Data\RateLimitBuckets;
use TraceXact\Data\Times;
use TraceXact\Time\Clock;

/**
 * This class counts tries in fixed windows kept in MySQL.
 *
 * A try needs room in every window it names. It counts in all of them only then. A try that's
 * turned away counts nowhere. Each row's key is an HMAC-SHA256 of the window and the address
 * or email. The key for it is TOKEN_SECRET.
 */
final readonly class RateLimiter
{
    /** A row stays this long after its longest window could have ended. */
    private const KEEP_SECONDS = 86_400;

    /**
     * @param Closure(): bool $sweepNow It says whether this try also deletes old rows.
     * @param bool $isOn Settings turns it off for the browser tests only. Nothing is counted then.
     */
    public function __construct(
        private Connection $db,
        private RateLimitBuckets $buckets,
        private SigningSecret $secret,
        private Clock $clock,
        private Closure $sweepNow,
        private bool $isOn = true,
    ) {}

    /**
     * About one try in a hundred deletes old rows.
     */
    public static function sometimes(): Closure
    {
        return static fn(): bool => random_int(1, 100) === 1;
    }

    /**
     * This method takes one try from every window named.
     *
     * @param list<array{Limit, string}> $tries It lists each window with the address or email it
     * counts.
     * @return int It's the number of seconds to wait. The number is rounded up. 0 means the try
     * went through.
     */
    public function take(array $tries): int
    {
        if (!$this->isOn) {
            return 0;
        }

        $now = $this->clock->now();
        $nowMs = Times::toMilliseconds($now);

        $windows = [];

        foreach ($tries as [$limit, $subject]) {
            $windows[$this->bucket($limit, $subject)] = $limit;
        }

        // Every try locks its rows in the same order.
        // Two tries can't each hold a row the other waits on.
        ksort($windows, SORT_STRING);
        $keys = array_map(strval(...), array_keys($windows));

        $wait = $this->db->transaction(function () use ($windows, $keys, $now, $nowMs): int {
            $this->buckets->open($keys, $now);
            $rows = $this->buckets->lock($keys);

            $waitMs = 0;
            $next = [];

            foreach ($windows as $key => $limit) {
                $key = (string) $key;
                $startMs = Times::toMilliseconds($rows[$key]['start']);
                $count = $rows[$key]['tries'];
                $lengthMs = $limit->seconds() * 1000;

                if ($startMs + $lengthMs <= $nowMs) {
                    $startMs = $nowMs;
                    $count = 0;
                }

                if ($count >= $limit->tries()) {
                    $waitMs = max($waitMs, $startMs + $lengthMs - $nowMs);
                }

                $next[$key] = [$startMs, $count + 1];
            }

            if ($waitMs > 0) {
                return intdiv($waitMs + 999, 1000);
            }

            foreach ($next as $key => [$startMs, $count]) {
                $this->buckets->save((string) $key, Times::fromMilliseconds($startMs), $count);
            }

            return 0;
        });

        if (($this->sweepNow)()) {
            try {
                $this->buckets->deleteStartedBefore(
                    Times::fromMilliseconds($nowMs - (Limit::longestSeconds() + self::KEEP_SECONDS) * 1000),
                );
            } catch (PDOException $e) {
                // The try already counted. A sweep that fails waits for a later try.
                error_log('The rate limit sweep failed: ' . $e->getMessage());
            }
        }

        return $wait;
    }

    /**
     * This method forgets every try of one window.
     */
    public function lift(Limit $limit, string $subject): void
    {
        $this->buckets->delete($this->bucket($limit, $subject));
    }

    private function bucket(Limit $limit, string $subject): string
    {
        return hash_hmac('sha256', $limit->value . "\n" . $subject, $this->secret->bytes(), true);
    }
}
