<?php

declare(strict_types=1);

namespace TraceXact\Tests\Unit;

use PHPUnit\Framework\TestCase;
use TraceXact\Security\RandomToken;

final class RandomTokenTest extends TestCase
{
    public function testATokenIs32RandomBytesInBase64url(): void
    {
        $first = RandomToken::make();

        // 32 bytes make ceil(32 * 4 / 3) = 43 characters without padding.
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/D', $first);
        self::assertNotSame($first, RandomToken::make());
        self::assertTrue(RandomToken::hasShape($first));
        self::assertFalse(RandomToken::hasShape("{$first}\n"));
    }
}
