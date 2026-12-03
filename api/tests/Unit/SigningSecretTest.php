<?php

declare(strict_types=1);

namespace TraceXact\Tests\Unit;

use PHPUnit\Framework\TestCase;
use TraceXact\Config\ConfigError;
use TraceXact\Security\SigningSecret;

final class SigningSecretTest extends TestCase
{
    public function testAnEmptySecretIsRefused(): void
    {
        $previous = getenv('TOKEN_SECRET');
        putenv('TOKEN_SECRET=');

        try {
            $this->expectExceptionObject(
                new ConfigError('TOKEN_SECRET is empty. Copy .env.example to .env and fill it in.'),
            );
            SigningSecret::fromEnvironment();
        } finally {
            putenv('TOKEN_SECRET=' . (string) $previous);
        }
    }

    public function testASecretThatIsNotBase64IsRefused(): void
    {
        $this->expectExceptionObject(new ConfigError("TOKEN_SECRET isn't valid Base64."));

        SigningSecret::fromBase64('not base64!');
    }

    public function testThirtyOneBytesAreTooFew(): void
    {
        $this->expectExceptionObject(new ConfigError('TOKEN_SECRET must be at least 32 bytes in Base64.'));

        SigningSecret::fromBase64(base64_encode(str_repeat('k', 31)));
    }

    public function testThirtyTwoBytesAreEnough(): void
    {
        $secret = SigningSecret::fromBase64(base64_encode(str_repeat('k', 32)));

        self::assertSame(str_repeat('k', 32), $secret->bytes());
    }

    public function testNoMessageShowsTheValue(): void
    {
        $value = base64_encode('a secret that is far too short');

        try {
            SigningSecret::fromBase64($value);
            self::fail('A short secret was accepted.');
        } catch (ConfigError $e) {
            self::assertStringNotContainsString($value, $e->getMessage());
        }
    }

    public function testADumpHidesTheSecret(): void
    {
        $secret = SigningSecret::fromBase64(base64_encode(str_repeat('k', 32)));

        self::assertStringNotContainsString(str_repeat('k', 32), print_r($secret, true));
    }
}
