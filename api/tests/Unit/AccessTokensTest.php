<?php

declare(strict_types=1);

namespace TraceXact\Tests\Unit;

use Firebase\JWT\JWT;
use PHPUnit\Framework\TestCase;
use TraceXact\Data\Times;
use TraceXact\Ids\UuidV7;
use TraceXact\Security\AccessTokens;
use TraceXact\Security\SigningSecret;
use TraceXact\Tests\Support\FakeClock;
use TraceXact\Tests\Support\Http;

final class AccessTokensTest extends TestCase
{
    private FakeClock $clock;
    private AccessTokens $tokens;
    private string $userId;

    protected function setUp(): void
    {
        // 2030-01-01 12:00:00 UTC is 1,893,499,200 seconds after the epoch.
        $this->clock = new FakeClock('2030-01-01 12:00:00.000');
        $this->tokens = new AccessTokens(SigningSecret::fromBase64(Http::TEST_SECRET), $this->clock);
        $this->userId = UuidV7::generate();
    }

    public function testATokenNamesOnlyTheIssuerTheUserAndTwoTimes(): void
    {
        $token = $this->tokens->issue($this->userId);
        [$header, $payload] = explode('.', $token);

        self::assertSame(['typ' => 'JWT', 'alg' => 'HS256'], self::part($header));
        self::assertSame([
            'iss' => 'tracexact',
            'sub' => UuidV7::toText($this->userId),
            'iat' => 1_893_499_200,
            'exp' => 1_893_499_200 + 900,
        ], self::part($payload));
    }

    public function testATokenGivesBackItsUser(): void
    {
        self::assertSame($this->userId, $this->tokens->read($this->tokens->issue($this->userId))?->userId);
    }

    public function testATokenKnowsItsMillisecond(): void
    {
        $at = Times::fromMilliseconds(1_893_499_199_123);
        $claims = $this->tokens->read($this->tokens->issue($this->userId, $at));

        self::assertSame(1_893_499_199_123, $claims?->issuedAt);
        self::assertFalse($claims->isOlderThan(null));
        self::assertFalse($claims->isOlderThan(Times::fromMilliseconds(1_893_499_199_122)));
        // A password that changed in the same millisecond ends the token too.
        self::assertTrue($claims->isOlderThan($at));
    }

    public function testATokenHoldsFor899SecondsAndNotFor900(): void
    {
        $token = $this->tokens->issue($this->userId);

        $this->clock->advance(899);
        self::assertSame($this->userId, $this->tokens->read($token)?->userId);

        $this->clock->advance(1);
        self::assertNull($this->tokens->read($token));
    }

    public function testATokenFromTheFutureIsRefused(): void
    {
        $token = $this->tokens->issue($this->userId);
        $this->clock->advance(-1);

        self::assertNull($this->tokens->read($token));
    }

    public function testAnotherKeyIsRefused(): void
    {
        $other = new AccessTokens(SigningSecret::fromBase64(base64_encode(str_repeat('k', 32))), $this->clock);

        self::assertNull($this->tokens->read($other->issue($this->userId)));
    }

    public function testAnotherIssuerIsRefused(): void
    {
        $token = JWT::encode(
            [
                'iss' => 'elsewhere',
                'sub' => UuidV7::toText($this->userId),
                'iat' => 1_893_499_200,
                'exp' => 1_893_500_100,
            ],
            str_repeat("\0", 32),
            'HS256',
        );

        self::assertNull($this->tokens->read($token));
    }

    public function testATokenWithoutASignatureIsRefused(): void
    {
        // A forged token has a made-up body and "none" as its algorithm.
        $header = self::encode(['typ' => 'JWT', 'alg' => 'none']);
        $payload = self::encode([
            'iss' => 'tracexact',
            'sub' => UuidV7::toText($this->userId),
            'iat' => 1_893_499_200,
            'exp' => 1_893_500_100,
        ]);

        self::assertNull($this->tokens->read("{$header}.{$payload}."));
    }

    public function testAChangedBodyIsRefused(): void
    {
        [$header, , $signature] = explode('.', $this->tokens->issue($this->userId));
        $payload = self::encode([
            'iss' => 'tracexact',
            'sub' => UuidV7::toText(UuidV7::generate()),
            'iat' => 1_893_499_200,
            'exp' => 1_893_500_100,
        ]);

        self::assertNull($this->tokens->read("{$header}.{$payload}.{$signature}"));
    }

    public function testGarbageIsRefused(): void
    {
        self::assertNull($this->tokens->read(''));
        self::assertNull($this->tokens->read('not.a.token'));
        self::assertNull($this->tokens->read('a.b'));
    }

    /**
     * @return array<string, mixed>
     */
    private static function part(string $encoded): array
    {
        $decoded = json_decode(
            (string) base64_decode(strtr($encoded, '-_', '+/'), true),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        self::assertIsArray($decoded);

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function encode(array $data): string
    {
        return rtrim(strtr(base64_encode(json_encode($data, JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
    }
}
