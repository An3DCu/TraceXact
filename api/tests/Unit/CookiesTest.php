<?php

declare(strict_types=1);

namespace TraceXact\Tests\Unit;

use PHPUnit\Framework\TestCase;
use TraceXact\Http\Cookies;

final class CookiesTest extends TestCase
{
    public function testOverHttpTheCookiesAreStrictAndNotSecure(): void
    {
        // 30 days are 30 * 86,400 = 2,592,000 seconds.
        self::assertSame([
            'tx_refresh=R; Max-Age=2592000; Path=/api/auth; HttpOnly; SameSite=Strict',
            'tx_csrf=C; Max-Age=2592000; Path=/; SameSite=Strict',
        ], (new Cookies(false))->signIn('R', 'C'));
    }

    public function testOverHttpsBothCookiesAreSecure(): void
    {
        self::assertSame([
            'tx_refresh=R; Max-Age=2592000; Path=/api/auth; HttpOnly; SameSite=Strict; Secure',
            'tx_csrf=C; Max-Age=2592000; Path=/; SameSite=Strict; Secure',
        ], (new Cookies(true))->signIn('R', 'C'));
    }

    public function testClearingEndsBothCookiesOnTheirOwnPaths(): void
    {
        self::assertSame([
            'tx_refresh=; Max-Age=0; Path=/api/auth; HttpOnly; SameSite=Strict',
            'tx_csrf=; Max-Age=0; Path=/; SameSite=Strict',
        ], (new Cookies(false))->clear());
    }

    public function testACsrfTokenIs32RandomBytesInBase64url(): void
    {
        $first = Cookies::newCsrfToken();

        // 32 bytes make ceil(32 * 4 / 3) = 43 characters without padding.
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $first);
        self::assertNotSame($first, Cookies::newCsrfToken());
    }
}
