<?php

declare(strict_types=1);

namespace TraceXact\Tests\Unit;

use LogicException;
use PDO;
use PHPUnit\Framework\TestCase;
use TraceXact\Tests\Support\Http;

final class ErrorsTest extends TestCase
{
    private string $log = '';

    private string $previousLog = '';

    protected function setUp(): void
    {
        $this->log = (string) tempnam(sys_get_temp_dir(), 'log');
        $this->previousLog = (string) ini_get('error_log');
        ini_set('error_log', $this->log);
    }

    protected function tearDown(): void
    {
        ini_set('error_log', $this->previousLog);
        unlink($this->log);
    }

    public function testAnErrorAnswersWithATitleOnly(): void
    {
        $answer = Http::send('GET', '/api/health', connect: self::failing());

        self::assertSame(500, $answer->status);
        self::assertSame(
            ['type' => 'about:blank', 'title' => 'Something went wrong on our side.', 'status' => 500],
            $answer->json(),
        );
    }

    public function testAnErrorLeavesOutItsMessageAndTrace(): void
    {
        $body = Http::send('GET', '/api/health', connect: self::failing())->body;

        self::assertStringNotContainsString('SQLSTATE', $body);
        self::assertStringNotContainsString('LogicException', $body);
        self::assertStringNotContainsString('.php', $body);
        self::assertStringNotContainsString('#0', $body);
    }

    public function testTheLogKeepsWhatTheAnswerLeavesOut(): void
    {
        Http::send('GET', '/api/health', connect: self::failing());

        $log = (string) file_get_contents($this->log);
        self::assertStringContainsString('LogicException', $log);
        self::assertStringContainsString("SQLSTATE[42S02]: Table 'users' doesn't exist", $log);
    }

    public function testDebugAddsTheClassMessageAndPlace(): void
    {
        $data = Http::send('GET', '/api/health', connect: self::failing(), debug: true)->json();

        self::assertIsArray($data['debug'] ?? null);
        self::assertSame(LogicException::class, $data['debug']['exception']);
        self::assertSame("SQLSTATE[42S02]: Table 'users' doesn't exist", $data['debug']['message']);
        self::assertIsString($data['debug']['at']);
        self::assertStringStartsWith('tests/Unit/ErrorsTest.php:', $data['debug']['at']);
    }

    /**
     * This method returns a database step that breaks in a way the health check doesn't expect.
     *
     * @return \Closure(): PDO
     */
    private static function failing(): \Closure
    {
        return static fn(): PDO => throw new LogicException("SQLSTATE[42S02]: Table 'users' doesn't exist");
    }
}
