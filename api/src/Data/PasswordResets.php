<?php

declare(strict_types=1);

namespace TraceXact\Data;

use DateTimeImmutable;
use PDO;

/**
 * This class reads and writes the password_resets table. An account has one row at most.
 */
final readonly class PasswordResets
{
    public function __construct(
        private Connection $db,
    ) {}

    /**
     * This method stores an account's newest link. The one before it stops working.
     *
     * @param string $userId It holds 16 bytes.
     */
    public function replace(string $userId, string $tokenHash, DateTimeImmutable $expiresAt): void
    {
        $this->db->pdo()->prepare(
            'INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, ?) AS new'
            . ' ON DUPLICATE KEY UPDATE token_hash = new.token_hash, expires_at = new.expires_at',
        )->execute([$userId, $tokenHash, Times::toSql($expiresAt)]);
    }

    /**
     * This method takes a link out of the table. Of two requests with one link only the first gets it.
     *
     * @return ?string It's the account's id as 16 bytes. Null means the link doesn't work.
     */
    public function take(string $tokenHash, DateTimeImmutable $now): ?string
    {
        $find = $this->db->pdo()->prepare(
            'SELECT user_id FROM password_resets WHERE token_hash = ? AND expires_at > ? FOR UPDATE',
        );
        $find->execute([$tokenHash, Times::toSql($now)]);
        $userId = $find->fetch(PDO::FETCH_COLUMN);

        if (!is_string($userId)) {
            return null;
        }

        $this->db->pdo()->prepare('DELETE FROM password_resets WHERE user_id = ?')->execute([$userId]);

        return $userId;
    }
}
