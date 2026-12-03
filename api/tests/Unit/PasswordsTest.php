<?php

declare(strict_types=1);

namespace TraceXact\Tests\Unit;

use PHPUnit\Framework\TestCase;
use TraceXact\Security\Passwords;

final class PasswordsTest extends TestCase
{
    public function testAHashIsArgon2idAt19MiBAndTwoPasses(): void
    {
        // 19 MiB is 19 * 1024 = 19,456 KiB.
        self::assertStringStartsWith('$argon2id$v=19$m=19456,t=2,p=1$', Passwords::hash('correct horse'));
    }

    public function testAHashMatchesOnlyItsPassword(): void
    {
        $hash = Passwords::hash('correct horse');

        self::assertTrue(Passwords::verify('correct horse', $hash));
        self::assertFalse(Passwords::verify('correct horsE', $hash));
    }

    public function testTheStandInHasTheSameSettingsAsEveryStoredHash(): void
    {
        self::assertSame(
            password_get_info(Passwords::hash('x')),
            password_get_info(Passwords::STAND_IN),
        );
    }

    public function testAnUnknownEmailNeverPasses(): void
    {
        self::assertFalse(Passwords::verify('anything', null));
    }
}
