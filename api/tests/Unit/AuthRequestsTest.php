<?php

declare(strict_types=1);

namespace TraceXact\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TraceXact\Tests\Support\Http;

/**
 * These checks all come before the database. The tests run without one.
 */
final class AuthRequestsTest extends TestCase
{
    private const JSON = ['Content-Type' => 'application/json', 'Origin' => Http::ORIGIN];

    /**
     * @return iterable<string, array{string}>
     */
    public static function signInRoutes(): iterable
    {
        yield 'register' => ['/api/auth/register'];
        yield 'log in' => ['/api/auth/login'];
        yield 'refresh' => ['/api/auth/refresh'];
    }

    #[DataProvider('signInRoutes')]
    public function testWithoutAnOriginNothingHappens(string $path): void
    {
        $answer = Http::send('POST', $path, ['Content-Type' => 'application/json'], '{}');

        self::assertSame(403, $answer->status);
        self::assertSame("This request didn't come from the shop.", $answer->json()['title']);
    }

    #[DataProvider('signInRoutes')]
    public function testAnotherSitesOriginIsRefused(string $path): void
    {
        $answer = Http::send('POST', $path, ['Origin' => 'https://elsewhere.example'] + self::JSON, '{}');

        self::assertSame(403, $answer->status);
    }

    public function testTheOriginMustMatchExactly(): void
    {
        // Each is the shop's address changed a little. One has a trailing slash. One has another
        // port. One has another scheme.
        foreach (['http://localhost:8080/', 'http://localhost:8081', 'https://localhost:8080'] as $origin) {
            $answer = Http::send('POST', '/api/auth/login', ['Origin' => $origin] + self::JSON, '{}');

            self::assertSame(403, $answer->status, $origin);
        }
    }

    public function testRefreshNeedsTheCsrfHeaderToMatchTheCookie(): void
    {
        $cookies = ['tx_csrf' => 'token-a', 'tx_refresh' => str_repeat('r', 43)];

        $none = Http::send('POST', '/api/auth/refresh', ['Origin' => Http::ORIGIN], cookies: $cookies);
        $wrong = Http::send(
            'POST',
            '/api/auth/refresh',
            ['Origin' => Http::ORIGIN, 'X-CSRF-Token' => 'token-b'],
            cookies: $cookies,
        );
        $noCookie = Http::send('POST', '/api/auth/refresh', ['Origin' => Http::ORIGIN, 'X-CSRF-Token' => '']);

        self::assertSame(403, $none->status);
        self::assertSame(403, $wrong->status);
        self::assertSame(403, $noCookie->status);
    }

    public function testAnotherContentTypeGets415(): void
    {
        $answer = Http::send(
            'POST',
            '/api/auth/register',
            ['Content-Type' => 'text/plain', 'Origin' => Http::ORIGIN],
            '{"email": "casey@example.test"}',
        );

        self::assertSame(415, $answer->status);
        self::assertSame('Send the body as JSON.', $answer->json()['title']);
    }

    public function testACharsetAfterTheTypeIsFine(): void
    {
        $answer = Http::send(
            'POST',
            '/api/auth/register',
            ['Content-Type' => 'application/json; charset=utf-8', 'Origin' => Http::ORIGIN],
            '{}',
        );

        // Past the type check, the empty object gets its missing fields named.
        self::assertSame(400, $answer->status);
        self::assertSame('Some fields need a second look.', $answer->json()['title']);
    }

    public function testBrokenJsonGets400(): void
    {
        $answer = Http::send('POST', '/api/auth/login', self::JSON, '{"email": ');

        self::assertSame(400, $answer->status);
        self::assertSame("The body isn't valid JSON.", $answer->json()['title']);
    }

    public function testJsonThatIsNotAnObjectGets400(): void
    {
        foreach (['["casey@example.test"]', '"casey"', '7'] as $body) {
            $answer = Http::send('POST', '/api/auth/login', self::JSON, $body);

            self::assertSame(400, $answer->status, $body);
            self::assertSame('Send the fields as a JSON object.', $answer->json()['title'], $body);
        }
    }

    public function testWrongFieldsAreNamedBeforeAnyTryIsCounted(): void
    {
        // Without a database, a counted try would end in a 500.
        $answer = Http::send('POST', '/api/auth/register', self::JSON, '{"role": "admin"}');

        self::assertSame(400, $answer->status);
        self::assertSame(
            ['email', 'password', 'name', 'role'],
            array_column(self::problems($answer->json()), 'field'),
        );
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
