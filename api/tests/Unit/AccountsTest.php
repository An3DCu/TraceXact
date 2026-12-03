<?php

declare(strict_types=1);

namespace TraceXact\Tests\Unit;

use LogicException;
use PDO;
use PHPUnit\Framework\TestCase;
use TraceXact\Accounts\Accounts;
use TraceXact\Data\Connection;
use TraceXact\Data\Users;

final class AccountsTest extends TestCase
{
    public function testAPasswordOver128CharactersIsWrongBeforeAnyLookUpOrHash(): void
    {
        // The account lookup comes before the hash. Here any lookup would throw.
        $accounts = new Accounts(new Users(new Connection(
            static fn(): PDO => throw new LogicException('Log in looked the email up.'),
        )));

        self::assertNull($accounts->logIn('casey@example.test', str_repeat('a', 129)));
    }

    public function testAPasswordOf128CharactersIsLookedUp(): void
    {
        $accounts = new Accounts(new Users(new Connection(
            static fn(): PDO => throw new LogicException('Log in looked the email up.'),
        )));

        $this->expectExceptionObject(new LogicException('Log in looked the email up.'));
        $accounts->logIn('casey@example.test', str_repeat('a', 128));
    }
}
