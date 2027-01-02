<?php

declare(strict_types=1);

namespace TraceXact\Data;

use DateTimeImmutable;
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
        $statement = $this->db->pdo()->prepare(
            'SELECT id, email, name, role, password_changed_at FROM users WHERE id = ?',
        );
        $statement->execute([$id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? self::user($row) : null;
    }

    /**
     * This method finds an account and its password hash by the exact email.
     *
     * @return ?array{user: User, hash: string}
     */
    public function findWithHash(string $email): ?array
    {
        $statement = $this->db->pdo()->prepare(
            'SELECT id, email, name, role, password_hash, password_changed_at FROM users WHERE email = ?',
        );
        $statement->execute([$email]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        if (!is_array($row)) {
            return null;
        }

        $user = self::user($row);

        // The column's collation matches "cásey" to "casey". At log in each spelling would get its
        // own tries per email. Only the exact bytes count as the account's email.
        if (!hash_equals($user->email, $email)) {
            return null;
        }

        return ['user' => $user, 'hash' => self::text($row, 'password_hash')];
    }

    /**
     * This method reads the staff accounts sorted by name and then by email. The admin isn't one of
     * them.
     *
     * @return list<User>
     */
    public function staff(): array
    {
        $statement = $this->db->pdo()->prepare(
            'SELECT id, email, name, role, password_changed_at FROM users WHERE role = ? ORDER BY name, email',
        );
        $statement->execute([User::STAFF]);

        return array_map(self::user(...), array_values($statement->fetchAll(PDO::FETCH_ASSOC)));
    }

    /**
     * This method turns a staff account into a customer's. The account can come back later.
     *
     * @param string $id It holds 16 bytes.
     * @return bool False means the id isn't a staff account's.
     */
    public function takeOffStaff(string $id): bool
    {
        $update = $this->db->pdo()->prepare(
            "UPDATE users SET role = 'customer', was_staff = TRUE WHERE id = ? AND role = 'staff'",
        );
        $update->execute([$id]);

        return $update->rowCount() === 1;
    }

    /**
     * This method puts a customer back on the staff. It only takes an account that was there before.
     *
     * @param string $id It holds 16 bytes.
     * @return bool False means the account isn't a customer's or was never removed from the staff.
     */
    public function putBackOnStaff(string $id): bool
    {
        $update = $this->db->pdo()->prepare(
            "UPDATE users SET role = 'staff' WHERE id = ? AND role = 'customer' AND was_staff",
        );
        $update->execute([$id]);

        return $update->rowCount() === 1;
    }

    /**
     * @param string $id It holds 16 bytes.
     */
    public function setPassword(
        string $id,
        #[SensitiveParameter]
        string $passwordHash,
        DateTimeImmutable $at,
    ): void {
        $this->db->pdo()->prepare('UPDATE users SET password_hash = ?, password_changed_at = ? WHERE id = ?')
            ->execute([$passwordHash, Times::toSql($at), $id]);
    }

    /**
     * This method reads an account and locks it until the transaction ends.
     *
     * @param string $id It holds 16 bytes.
     */
    public function lock(string $id): ?User
    {
        $statement = $this->db->pdo()->prepare(
            'SELECT id, email, name, role, password_changed_at FROM users WHERE id = ? FOR UPDATE',
        );
        $statement->execute([$id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? self::user($row) : null;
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
            ($row['password_changed_at'] ?? null) === null
                ? null
                : Times::fromSql(self::text($row, 'password_changed_at')),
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
