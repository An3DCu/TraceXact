<?php

declare(strict_types=1);

namespace TraceXact\Tests\Database;

use PDO;
use PDOException;
use TraceXact\Ids\UuidV7;

final class TablesTest extends DatabaseTestCase
{
    public function testANewUserIsACustomerWithBothTimes(): void
    {
        $id = $this->addUser('casey@example.test');

        $row = self::row('SELECT role, created_at, updated_at FROM users');

        self::assertSame('customer', $row['role']);
        self::assertNotNull($row['created_at']);
        self::assertNotNull($row['updated_at']);
        self::assertSame(16, strlen($id));
    }

    public function testAnEmailWithCapitalsIsRefused(): void
    {
        $this->expectException(PDOException::class);
        $this->expectExceptionMessageMatches('/users_email_lowercase/');

        $this->addUser('Casey@example.test');
    }

    public function testAnEmailIsStoredOnlyOnce(): void
    {
        $this->addUser('casey@example.test');

        $this->expectException(PDOException::class);
        $this->expectExceptionMessageMatches('/Duplicate entry/');

        $this->addUser('casey@example.test');
    }

    public function testARoleOutsideTheThreeIsRefused(): void
    {
        $this->expectException(PDOException::class);

        $this->addUser('casey@example.test', 'owner');
    }

    public function testTheThreeRolesAreAccepted(): void
    {
        $this->addUser('a@example.test', 'customer');
        $this->addUser('b@example.test', 'staff');
        $this->addUser('c@example.test', 'admin');

        self::assertSame(3, self::rowCount('users'));
    }

    public function testDeletingAUserDeletesTheirRefreshTokens(): void
    {
        $user = $this->addUser('casey@example.test');
        $this->addToken($user, hash('sha256', 'first', true));
        $this->addToken($user, hash('sha256', 'second', true));

        $delete = self::db()->prepare('DELETE FROM users WHERE id = ?');
        $delete->execute([$user]);

        self::assertSame(0, self::rowCount('refresh_tokens'));
    }

    public function testATokenHashIsStoredOnlyOnce(): void
    {
        $user = $this->addUser('casey@example.test');
        $this->addToken($user, hash('sha256', 'same', true));

        $this->expectException(PDOException::class);
        $this->expectExceptionMessageMatches('/Duplicate entry/');

        $this->addToken($user, hash('sha256', 'same', true));
    }

    public function testATokenHashMustBeThirtyTwoBytes(): void
    {
        $user = $this->addUser('casey@example.test');

        $this->expectException(PDOException::class);

        $this->addToken($user, str_repeat('x', 33));
    }

    private function addUser(string $email, ?string $role = null): string
    {
        $id = UuidV7::generate();
        $columns = $role === null ? '(id, email, name, password_hash)' : '(id, email, name, password_hash, role)';
        $values = $role === null ? '(?, ?, ?, ?)' : '(?, ?, ?, ?, ?)';
        $insert = self::db()->prepare("INSERT INTO users {$columns} VALUES {$values}");
        $params = [$id, $email, 'Casey Demo', 'not a hash'];

        if ($role !== null) {
            $params[] = $role;
        }

        $insert->execute($params);

        return $id;
    }

    private function addToken(string $user, string $hash): void
    {
        $insert = self::db()->prepare(
            'INSERT INTO refresh_tokens (id, user_id, family_id, token_hash, expires_at)'
            . ' VALUES (?, ?, ?, ?, UTC_TIMESTAMP(3) + INTERVAL 30 DAY)',
        );
        $insert->bindValue(1, UuidV7::generate(), PDO::PARAM_LOB);
        $insert->bindValue(2, $user, PDO::PARAM_LOB);
        $insert->bindValue(3, UuidV7::generate(), PDO::PARAM_LOB);
        $insert->bindValue(4, $hash, PDO::PARAM_LOB);
        $insert->execute();
    }
}
