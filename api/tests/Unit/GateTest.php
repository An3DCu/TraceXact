<?php

declare(strict_types=1);

namespace TraceXact\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TraceXact\Tests\Support\Http;

final class GateTest extends TestCase
{
    public function testARouteThatDoesNotExistAsksForASignIn(): void
    {
        $answer = Http::send('GET', '/api/orders/1');

        self::assertSame(401, $answer->status);
        self::assertSame('application/problem+json', $answer->header('Content-Type'));
        self::assertSame(
            ['type' => 'about:blank', 'title' => 'Sign in first.', 'status' => 401],
            $answer->json(),
        );
    }

    public function testAnOpenPathWithAnotherMethodIsClosed(): void
    {
        self::assertSame(401, Http::send('POST', '/api/health')->status);
    }

    public function testAQueryStringKeepsAnOpenRouteOpen(): void
    {
        // With no database the health check answers 503. The gate let it through.
        self::assertSame(503, Http::send('GET', '/api/health?probe=1')->status);
    }

    public function testTheOverrideHeaderCannotChangeTheMethod(): void
    {
        $answer = Http::send('POST', '/api/health', ['X-HTTP-Method-Override' => 'GET']);

        self::assertSame(401, $answer->status);
    }

    public function testTheMethodFieldCannotChangeTheMethod(): void
    {
        self::assertSame(401, Http::send('POST', '/api/health?_method=GET')->status);
    }

    public function testABodyOfExactly8KiBPassesTheLimit(): void
    {
        $answer = Http::send('GET', '/api/health', ['Content-Length' => '8192']);

        self::assertSame(503, $answer->status);
    }

    public function testABodyOneByteOver8KiBIsTurnedAway(): void
    {
        $answer = Http::send('GET', '/api/health', ['Content-Length' => '8193']);

        self::assertSame(413, $answer->status);
        self::assertSame('The request is too large.', $answer->json()['title']);
    }

    public function testOnlyTheWebhookTakes64KiB(): void
    {
        $send = static fn(string $method, string $path, int $length): int => Http::send(
            $method,
            $path,
            ['Content-Length' => (string) $length],
        )->status;

        // With no database an answer past the gate is a 500.
        self::assertSame(500, $send('POST', '/api/payments/webhook', 65_536));
        self::assertSame(413, $send('POST', '/api/payments/webhook', 65_537));
        self::assertSame(413, $send('GET', '/api/payments/webhook', 8_193));
        self::assertSame(413, $send('POST', '/api/payments/webhook/', 8_193));
        self::assertSame(413, $send('POST', '/api/checkout', 8_193));
    }

    public function testTheWebhooksBodyIsMeasuredWithoutALength(): void
    {
        self::assertSame(500, Http::send('POST', '/api/payments/webhook', [], str_repeat('a', 65_536))->status);
        self::assertSame(413, Http::send('POST', '/api/payments/webhook', [], str_repeat('a', 65_537))->status);
    }

    public function testTheLimitComesBeforeTheSignInCheck(): void
    {
        self::assertSame(413, Http::send('POST', '/api/orders', ['Content-Length' => '100000'])->status);
    }

    /**
     * @return iterable<string, array{string, string, array<string, string>}>
     */
    public static function answers(): iterable
    {
        yield 'an open route' => ['GET', '/api/health', []];
        yield 'a closed route' => ['GET', '/api/orders', []];
        yield 'a body too large' => ['POST', '/api/orders', ['Content-Length' => '9000']];
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('answers')]
    public function testEveryAnswerCarriesTheSafetyHeaders(string $method, string $uri, array $headers): void
    {
        $answer = Http::send($method, $uri, $headers);

        self::assertSame('nosniff', $answer->header('X-Content-Type-Options'));
        self::assertSame('no-store', $answer->header('Cache-Control'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function crossSite(): iterable
    {
        yield 'a preflight to an open route' => ['OPTIONS', '/api/health'];
        yield 'a read of an open route' => ['GET', '/api/health'];
        yield 'a write to a closed route' => ['POST', '/api/orders'];
    }

    #[DataProvider('crossSite')]
    public function testNoAnswerSendsCorsHeaders(string $method, string $uri): void
    {
        $answer = Http::send($method, $uri, [
            'Origin' => 'https://elsewhere.example',
            'Access-Control-Request-Method' => 'POST',
        ]);

        foreach (array_keys($answer->headers) as $name) {
            self::assertStringStartsNotWith('access-control-', strtolower((string) $name));
        }
    }
}
