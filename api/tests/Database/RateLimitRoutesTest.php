<?php

declare(strict_types=1);

namespace TraceXact\Tests\Database;

use PDO;
use TraceXact\Tests\Support\Http;

final class RateLimitRoutesTest extends RouteTestCase
{
    public function testTheFourthRegisterFromOneAddressGets429(): void
    {
        foreach (['a', 'b', 'c'] as $name) {
            $answer = $this->post('/api/auth/register', self::account($name), address: Http::ADDRESS);
            self::assertSame(201, $answer->status);
        }

        $answer = $this->post('/api/auth/register', self::account('d'), address: Http::ADDRESS);

        self::assertSame(429, $answer->status);
        self::assertSame('3600', $answer->header('Retry-After'));
        self::assertSame('application/problem+json', $answer->header('Content-Type'));
        self::assertSame(['type' => 'about:blank', 'title' => 'Too many tries.', 'status' => 429], $answer->json());
        self::assertSame(3, self::rowCount('users'));
    }

    public function testRegisterHasNoLimitWhenTheLimitsAreOff(): void
    {
        foreach (['a', 'b', 'c', 'd'] as $name) {
            $answer = Http::send(
                'POST',
                '/api/auth/register',
                ['Content-Type' => 'application/json', 'Origin' => Http::ORIGIN],
                json_encode(self::account($name), JSON_THROW_ON_ERROR),
                static fn(): PDO => self::db(),
                rateLimits: false,
            );
            self::assertSame(201, $answer->status);
        }

        self::assertSame(0, self::rowCount('rate_limits'));
    }

    public function testForwardedHeadersDoNotChangeTheAddress(): void
    {
        foreach (['a', 'b', 'c'] as $name) {
            $this->post('/api/auth/register', self::account($name), address: Http::ADDRESS);
        }

        $answer = $this->post('/api/auth/register', self::account('d'), [
            'X-Forwarded-For' => '203.0.113.7',
            'X-Real-IP' => '203.0.113.8',
            'Forwarded' => 'for=203.0.113.9',
        ], Http::ADDRESS);

        self::assertSame(429, $answer->status);
    }

    public function testTheSixthLogInFromOneAddressGets429(): void
    {
        foreach (range(1, 5) as $n) {
            $answer = $this->post(
                '/api/auth/login',
                ['email' => "u{$n}@example.test", 'password' => 'x'],
                address: Http::ADDRESS,
            );
            self::assertSame(401, $answer->status);
        }

        $answer = $this->post(
            '/api/auth/login',
            ['email' => 'u6@example.test', 'password' => 'x'],
            address: Http::ADDRESS,
        );

        self::assertSame(429, $answer->status);
        self::assertSame('60', $answer->header('Retry-After'));
    }

    public function testAKnownAndAnUnknownEmailGetTheSame429(): void
    {
        $this->register('casey@example.test');

        foreach (['casey@example.test', 'nobody@example.test'] as $email) {
            foreach (range(1, 5) as $ignored) {
                $this->post('/api/auth/login', ['email' => $email, 'password' => 'wrong horse']);
            }
        }

        $known = $this->post('/api/auth/login', ['email' => 'casey@example.test', 'password' => 'correct horse']);
        $unknown = $this->post('/api/auth/login', ['email' => 'nobody@example.test', 'password' => 'correct horse']);

        self::assertSame(429, $known->status);
        self::assertSame($known->body, $unknown->body);
        self::assertSame('900', $known->header('Retry-After'));
        self::assertSame('900', $unknown->header('Retry-After'));
    }

    public function testTheEleventhRefreshInAMinuteGets429(): void
    {
        $cookies = ['tx_csrf' => 'c', 'tx_refresh' => str_repeat('A', 43)];

        foreach (range(1, 10) as $ignored) {
            $answer = $this->send('POST', '/api/auth/refresh', self::fromPage($cookies), cookies: $cookies);
            self::assertSame(401, $answer->status);
        }

        $answer = $this->send('POST', '/api/auth/refresh', self::fromPage($cookies), cookies: $cookies);

        self::assertSame(429, $answer->status);
        self::assertSame('60', $answer->header('Retry-After'));
    }

    public function testTheSixtyFirstHealthCheckInAMinuteGets429(): void
    {
        foreach (range(1, 60) as $ignored) {
            self::assertSame(200, $this->send('GET', '/api/health')->status);
        }

        $answer = $this->send('GET', '/api/health');

        self::assertSame(429, $answer->status);
        self::assertSame('60', $answer->header('Retry-After'));
        self::assertSame(200, $this->send('GET', '/api/health', address: '192.0.2.99')->status);
    }

    /**
     * @return array{email: string, password: string, name: string}
     */
    private static function account(string $name): array
    {
        return ['email' => "{$name}@example.test", 'password' => 'correct horse', 'name' => $name];
    }
}
