<?php

declare(strict_types=1);

namespace TraceXact\Tests\Unit;

use PHPUnit\Framework\TestCase;
use TraceXact\Tests\Support\Http;

final class HealthTest extends TestCase
{
    public function testWithoutTheDatabaseTheHealthCheckSaysDown(): void
    {
        $answer = Http::send('GET', '/api/health');

        self::assertSame(503, $answer->status);
        self::assertSame('application/json', $answer->header('Content-Type'));
        self::assertSame(['status' => 'DOWN'], $answer->json());
    }
}
