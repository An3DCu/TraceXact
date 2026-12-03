<?php

declare(strict_types=1);

namespace TraceXact\Tests\Database;

use PDO;
use TraceXact\Tests\Support\Http;

final class HealthDatabaseTest extends DatabaseTestCase
{
    public function testWithTheDatabaseTheHealthCheckSaysUp(): void
    {
        $answer = Http::send('GET', '/api/health', connect: static fn(): PDO => self::db());

        self::assertSame(200, $answer->status);
        self::assertSame(['status' => 'UP'], $answer->json());
    }
}
