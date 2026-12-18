<?php

declare(strict_types=1);

namespace TraceXact\Tests\Database;

use PDOException;
use TraceXact\Data\Connection;
use TraceXact\Data\RefreshTokens;
use TraceXact\Data\Users;
use TraceXact\Security\RefreshChains;
use TraceXact\Services\AccountRules;
use TraceXact\Services\Accounts;
use TraceXact\Services\NewAccount;
use TraceXact\Tests\Support\FakeClock;

final class RegistrationTest extends DatabaseTestCase
{
    public function testRegisterStoresTheAccountAndItsFirstToken(): void
    {
        $registration = self::accounts(new FakeClock())->register(self::casey());

        self::assertSame(1, self::rowCount('users'));
        self::assertSame(1, self::rowCount('refresh_tokens'));
        self::assertSame(
            [$registration->user->id],
            self::column('SELECT user_id FROM refresh_tokens'),
        );
    }

    public function testAFailedTokenLeavesNoAccountBehind(): void
    {
        // A token lives 30 days. From the last day of 9999 its expiry falls in the year 10000.
        // MySQL's DATETIME stops at 9999. That makes the token's insert fail after the user's
        // insert went in.
        $accounts = self::accounts(new FakeClock('9999-12-31 12:00:00.000'));

        try {
            $accounts->register(self::casey());
            self::fail('The token insert should have failed.');
        } catch (PDOException) {
        }

        self::assertSame(0, self::rowCount('users'));
        self::assertSame(0, self::rowCount('refresh_tokens'));
    }

    private static function accounts(FakeClock $clock): Accounts
    {
        $db = new Connection(static fn() => self::db());

        return new Accounts($db, new Users($db), new RefreshChains($db, new RefreshTokens($db), $clock));
    }

    private static function casey(): NewAccount
    {
        return AccountRules::newAccount([
            'email' => 'casey@example.test',
            'password' => 'a long enough password',
            'name' => 'Casey Demo',
        ]);
    }
}
