<?php

declare(strict_types=1);

namespace TraceXact\Security;

use DateTimeImmutable;
use TraceXact\Data\Times;

/**
 * This class holds what a valid access token says.
 */
final readonly class TokenClaims
{
    /**
     * @param string $userId It holds 16 bytes.
     * @param int $issuedAt It's the Unix time in milliseconds.
     */
    public function __construct(
        public string $userId,
        public int $issuedAt,
    ) {}

    /**
     * @param ?DateTimeImmutable $moment Null stands for a password that never changed.
     */
    public function isOlderThan(?DateTimeImmutable $moment): bool
    {
        return $moment !== null && $this->issuedAt <= Times::toMilliseconds($moment);
    }
}
