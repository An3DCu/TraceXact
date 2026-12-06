<?php

declare(strict_types=1);

namespace TraceXact\Tests\Unit;

use LogicException;
use PDO;
use PHPUnit\Framework\TestCase;
use TraceXact\Data\Connection;
use TraceXact\Data\RefreshTokens;
use TraceXact\Data\Users;
use TraceXact\Security\RefreshChains;
use TraceXact\Services\Accounts;
use TraceXact\Tests\Support\FakeClock;

final class AccountsTest extends TestCase
{
    public function testAPasswordOver128CharactersIsWrongBeforeAnyLookUpOrHash(): void
    {
        // The account lookup comes before the hash. Here any lookup would throw.
        $accounts = self::accountsWithoutADatabase();

        self::assertNull($accounts->logIn('casey@example.test', str_repeat('a', 129)));
    }

    public function testAPasswordOf128CharactersIsLookedUp(): void
    {
        $accounts = self::accountsWithoutADatabase();

        $this->expectExceptionObject(new LogicException('Log in looked the email up.'));
        $accounts->logIn('casey@example.test', str_repeat('a', 128));
    }

    private static function accountsWithoutADatabase(): Accounts
    {
        // Any use of the database throws. The tests show which paths never reach it.
        $db = new Connection(static fn(): PDO => throw new LogicException('Log in looked the email up.'));

        return new Accounts($db, new Users($db), new RefreshChains($db, new RefreshTokens($db), new FakeClock()));
    }
}
