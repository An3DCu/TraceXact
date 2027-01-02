<?php

declare(strict_types=1);

namespace TraceXact\Data;

use DateTimeImmutable;
use PDO;

/**
 * This class reads and writes the refresh_tokens table. Each row holds a token's SHA-256 hash.
 *
 * The locking read and the changes after it belong in one transaction.
 */
final readonly class RefreshTokens
{
    public function __construct(
        private Connection $db,
    ) {}

    public function insert(
        string $id,
        string $userId,
        string $familyId,
        string $tokenHash,
        DateTimeImmutable $createdAt,
        DateTimeImmutable $expiresAt,
    ): void {
        $this->db->pdo()->prepare(
            'INSERT INTO refresh_tokens (id, user_id, family_id, token_hash, created_at, expires_at)'
            . ' VALUES (?, ?, ?, ?, ?, ?)',
        )->execute([$id, $userId, $familyId, $tokenHash, Times::toSql($createdAt), Times::toSql($expiresAt)]);
    }

    /**
     * This method reads a token's row. It locks the row until the transaction ends.
     */
    public function lockByHash(string $tokenHash): ?RefreshTokenRow
    {
        $statement = $this->db->pdo()->prepare(
            'SELECT id, user_id, family_id, expires_at, used_at, revoked_at FROM refresh_tokens'
            . ' WHERE token_hash = ? FOR UPDATE',
        );
        $statement->execute([$tokenHash]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        if (!is_array($row)) {
            return null;
        }

        return new RefreshTokenRow(
            self::text($row['id'] ?? null),
            self::text($row['user_id'] ?? null),
            self::text($row['family_id'] ?? null),
            Times::fromSql(self::text($row['expires_at'] ?? null)),
            is_string($row['used_at'] ?? null) ? Times::fromSql($row['used_at']) : null,
            is_string($row['revoked_at'] ?? null) ? Times::fromSql($row['revoked_at']) : null,
        );
    }

    public function markUsed(string $id, DateTimeImmutable $at): void
    {
        $this->db->pdo()->prepare('UPDATE refresh_tokens SET used_at = ? WHERE id = ?')
            ->execute([Times::toSql($at), $id]);
    }

    /**
     * This method ends every token in the chain that isn't ended yet.
     */
    public function revokeFamily(string $familyId, DateTimeImmutable $at): void
    {
        $this->db->pdo()->prepare(
            'UPDATE refresh_tokens SET revoked_at = ? WHERE family_id = ? AND revoked_at IS NULL',
        )->execute([Times::toSql($at), $familyId]);
    }

    /**
     * This method ends all of an account's tokens that are still open.
     *
     * @param string $userId It holds 16 bytes.
     */
    public function revokeUser(string $userId, DateTimeImmutable $at): void
    {
        $this->db->pdo()->prepare(
            'UPDATE refresh_tokens SET revoked_at = ? WHERE user_id = ? AND revoked_at IS NULL',
        )->execute([Times::toSql($at), $userId]);
    }

    /**
     * This method ends every unused token in the chain made before the cutoff.
     */
    public function revokeUnusedBefore(string $familyId, DateTimeImmutable $cutoff, DateTimeImmutable $at): void
    {
        $this->db->pdo()->prepare(
            'UPDATE refresh_tokens SET revoked_at = ?'
            . ' WHERE family_id = ? AND used_at IS NULL AND revoked_at IS NULL AND created_at < ?',
        )->execute([Times::toSql($at), $familyId, Times::toSql($cutoff)]);
    }

    private static function text(mixed $value): string
    {
        if (!is_string($value)) {
            throw new \UnexpectedValueException('A refresh_tokens column came back as something other than text.');
        }

        return $value;
    }
}
