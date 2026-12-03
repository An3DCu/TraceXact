<?php

declare(strict_types=1);

namespace TraceXact\Tests\Unit;

use Firebase\JWT\JWT;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TraceXact\Ids\UuidV7;
use TraceXact\Tests\Support\Http;

/**
 * Every token here fails before the gate looks anything up. The tests run without a database.
 */
final class GateTokenTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function badHeaders(): iterable
    {
        $claims = [
            'iss' => 'tracexact',
            'sub' => UuidV7::toText(UuidV7::generate()),
            'iat' => time(),
            'exp' => time() + 900,
        ];
        $encode = static fn(array $data): string => rtrim(
            strtr(base64_encode(json_encode($data, JSON_THROW_ON_ERROR)), '+/', '-_'),
            '=',
        );

        yield 'no signature' => ['Bearer ' . $encode(['typ' => 'JWT', 'alg' => 'none']) . '.' . $encode($claims) . '.'];
        yield 'another key' => ['Bearer ' . JWT::encode($claims, str_repeat('k', 32), 'HS256')];
        yield 'a lower-case scheme' => ['bearer ' . JWT::encode($claims, str_repeat("\0", 32), 'HS256')];
        yield 'the old header name' => ['Authentication: ' . JWT::encode($claims, str_repeat("\0", 32), 'HS256')];
        yield 'no token' => ['Bearer '];
        yield 'basic' => ['Basic Y2FzZXk6cGFzc3dvcmQ='];
    }

    #[DataProvider('badHeaders')]
    public function testAForgedOrMalformedTokenGets401(string $header): void
    {
        $answer = Http::send('GET', '/api/me', ['Authorization' => $header]);

        self::assertSame(401, $answer->status);
        self::assertSame('Sign in first.', $answer->json()['title']);
    }

    public function testABodyOf8KiBWithoutALengthReachesTheRoute(): void
    {
        // {"pad":"…"} has 10 characters around the padding. 8,182 more make 8,192 bytes.
        $body = '{"pad":"' . str_repeat('a', 8_182) . '"}';
        self::assertSame(8_192, strlen($body));

        $answer = Http::send('POST', '/api/auth/register', ['Content-Type' => 'application/json', 'Origin' => Http::ORIGIN], $body);

        // The route read the body. It named the unknown field.
        self::assertSame(400, $answer->status);
        self::assertContains('pad', array_column(self::problems($answer->json()), 'field'));
    }

    public function testABodyOneByteOverWithoutALengthGets413(): void
    {
        $body = '{"pad":"' . str_repeat('a', 8_183) . '"}';

        $answer = Http::send('POST', '/api/auth/register', ['Content-Type' => 'application/json', 'Origin' => Http::ORIGIN], $body);

        self::assertSame(413, $answer->status);
    }

    /**
     * @param array<mixed> $body
     * @return list<array<string, mixed>>
     */
    private static function problems(array $body): array
    {
        $problems = $body['problems'] ?? [];
        self::assertIsArray($problems);

        /** @var list<array<string, mixed>> $problems */
        return $problems;
    }
}
