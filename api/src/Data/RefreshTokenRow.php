<?php

declare(strict_types=1);

namespace TraceXact\Data;

use DateTimeImmutable;

/**
 * This is one stored refresh token without its hash.
 */
final readonly class RefreshTokenRow
{
    public function __construct(
        public string $id,
        public string $userId,
        public string $familyId,
        public DateTimeImmutable $expiresAt,
        public ?DateTimeImmutable $usedAt,
        public ?DateTimeImmutable $revokedAt,
    ) {}
}
