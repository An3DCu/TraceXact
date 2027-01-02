<?php

declare(strict_types=1);

namespace TraceXact\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TraceXact\Security\OpenRoutes;

final class OpenRoutesTest extends TestCase
{
    /**
     * A route added to the open list has to be added here too. That keeps every opening visible.
     */
    public function testTheOpenListIsExactlyThis(): void
    {
        self::assertSame([
            'GET /api/health',
            'POST /api/auth/register',
            'POST /api/auth/login',
            'POST /api/auth/refresh',
            'POST /api/auth/forgot-password',
            'POST /api/auth/reset-password',
            'GET /api/catalog',
            'GET /api/portfolio',
            'GET /api/team',
            'GET /api/about',
            'POST /api/payments/webhook',
        ], OpenRoutes::LIST);
    }

    public function testTheHealthCheckIsOpen(): void
    {
        self::assertTrue(OpenRoutes::isOpen('GET', '/api/health'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function closed(): iterable
    {
        yield 'another method' => ['POST', '/api/health'];
        yield 'a trailing slash' => ['GET', '/api/health/'];
        yield 'a longer path' => ['GET', '/api/health/x'];
        yield 'a shorter path' => ['GET', '/api'];
        yield 'capitals' => ['GET', '/API/HEALTH'];
        yield 'lower-case method' => ['get', '/api/health'];
    }

    #[DataProvider('closed')]
    public function testNothingElseMatches(string $method, string $path): void
    {
        self::assertFalse(OpenRoutes::isOpen($method, $path));
    }
}
