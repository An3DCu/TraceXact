<?php

declare(strict_types=1);

namespace TraceXact\Data;

use PDO;
use PDOException;
use SensitiveParameter;
use TraceXact\Services\EmailTaken;
use TraceXact\Services\User;

/**
 * This class reads and writes the users table.
 */
final readonly class Users
{
    /** This is MySQL's error number for a value that's already in a unique key. */
    private const DUPLICATE_KEY = 1062;

    public function __construct(
        private Connection $db,
    ) {}

    public function insert(User $user, #[SensitiveParameter] string $passwordHash): void
    {
        $statement = $this->db->pdo()->prepare(
            'INSERT INTO users (id, email, name, password_hash, role) VALUES (?, ?, ?, ?, ?)',
        );

        try {
            $statement->execute([$user->id, $user->email, $user->name, $passwordHash, $user->role]);
        } catch (PDOException $e) {
            $info = $e->errorInfo ?? [];

            if (($info[1] ?? null) === self::DUPLICATE_KEY && str_contains((string) ($info[2] ?? ''), 'users_email')) {
                throw new EmailTaken('That email belongs to another account.', 0, $e);
            }

            throw $e;
        }
    }

    public function find(string $id): ?User
    {
        $statement = $this->db->pdo()->prepare('SELECT id, email, name, role FROM users WHERE id = ?');
        $statement->execute([$id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? self::user($row) : null;
    }

    /**
     * This method finds an account and its password hash for log in.
     *
     * @return ?array{user: User, hash: string}
     */
    public function findWithHash(string $email): ?array
    {
        $statement = $this->db->pdo()->prepare(
            'SELECT id, email, name, role, password_hash FROM users WHERE email = ?',
        );
        $statement->execute([$email]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        if (!is_array($row)) {
            return null;
        }

        $user = self::user($row);

        // The column's collation matches "cásey" to "casey". Each spelling would get its own
        // tries per email. Only the exact bytes count as the account's email.
        if (!hash_equals($user->email, $email)) {
            return null;
        }

        return ['user' => $user, 'hash' => self::text($row, 'password_hash')];
    }

    public function adminExists(): bool
    {
        $statement = $this->db->pdo()->query("SELECT 1 FROM users WHERE role = 'admin' LIMIT 1");

        return $statement !== false && $statement->fetchColumn() !== false;
    }

    /**
     * @param array<mixed> $row
     */
    private static function user(array $row): User
    {
        return new User(
            self::text($row, 'id'),
            self::text($row, 'email'),
            self::text($row, 'name'),
            self::text($row, 'role'),
        );
    }

    /**
     * @param array<mixed> $row
     */
    private static function text(array $row, string $column): string
    {
        $value = $row[$column] ?? null;

        if (!is_string($value)) {
            throw new \UnexpectedValueException("users.{$column} came back as something other than text.");
        }

        return $value;
    }
}
