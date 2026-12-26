<?php

declare(strict_types=1);

namespace TraceXact\Data;

use DateTimeImmutable;

/**
 * This class writes the mock_sessions table. A session's order says whose it is.
 */
final readonly class MockSessions
{
    public function __construct(
        private Connection $db,
    ) {}

    /**
     * @param string $id It holds 16 bytes.
     * @param string $orderId It holds 16 bytes.
     */
    public function insert(string $id, string $orderId, DateTimeImmutable $expiresAt): void
    {
        $this->db->pdo()->prepare('INSERT INTO mock_sessions (id, order_id, expires_at) VALUES (?, ?, ?)')
            ->execute([$id, $orderId, Times::toSql($expiresAt)]);
    }
}
