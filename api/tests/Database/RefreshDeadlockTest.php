<?php

declare(strict_types=1);

namespace TraceXact\Tests\Database;

use PDO;
use PDOException;
use TraceXact\Config\DatabaseSettings;
use TraceXact\Data\Connection;
use TraceXact\Data\RefreshTokens;
use TraceXact\Security\RefreshChains;
use TraceXact\Tests\Support\FailingPdo;
use TraceXact\Tests\Support\Http;

final class RefreshDeadlockTest extends RouteTestCase
{
    /** This is MySQL's error number for a deadlock. */
    private const DEADLOCK = 1213;

    /** This is MySQL's error number for a lock that waited too long. */
    private const LOCK_WAIT = 1205;

    private string $token;

    /** @var array<string, string> */
    private array $cookies;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cookies = self::cookies($this->register());
        $this->token = $this->cookies['tx_refresh'];
    }

    public function testARefreshThatMeetsTwoDeadlocksRunsAgainAndGetsAToken(): void
    {
        $pdo = $this->failing('UPDATE refresh_tokens SET used_at', self::DEADLOCK, 2);

        self::assertNotNull($this->chains($pdo)->rotate($this->token));
        self::assertSame(2, $pdo->refused);
        // Each refused try rolled back. Only the last one left rows.
        self::assertSame(2, self::number('SELECT COUNT(*) FROM refresh_tokens'));
        self::assertSame(1, self::number('SELECT COUNT(*) FROM refresh_tokens WHERE used_at IS NOT NULL'));
    }

    public function testAThirdDeadlockReachesTheCaller(): void
    {
        $pdo = $this->failing('UPDATE refresh_tokens SET used_at', self::DEADLOCK, 3);

        try {
            $this->chains($pdo)->rotate($this->token);
            self::fail('The third deadlock should reach the caller.');
        } catch (PDOException $e) {
            self::assertSame(self::DEADLOCK, $e->errorInfo[1] ?? null);
        }

        self::assertSame(3, $pdo->refused);
        self::assertSame(0, self::number('SELECT COUNT(*) FROM refresh_tokens WHERE used_at IS NOT NULL'));
    }

    public function testAThirdDeadlockOnARefreshAnswers500WithoutItsText(): void
    {
        // The error goes to a log of its own. The test's output stays clean.
        $log = (string) tempnam(sys_get_temp_dir(), 'log');
        $previousLog = (string) ini_get('error_log');
        ini_set('error_log', $log);

        try {
            $answer = Http::send(
                'POST',
                '/api/auth/refresh',
                self::fromPage($this->cookies),
                connect: fn(): PDO => $this->failing('UPDATE refresh_tokens SET used_at', self::DEADLOCK, 3),
                clock: $this->clock,
                cookies: $this->cookies,
            );
            $logged = (string) file_get_contents($log);
        } finally {
            ini_set('error_log', $previousLog);
            unlink($log);
        }

        self::assertSame(500, $answer->status);
        self::assertSame(
            ['type' => 'about:blank', 'title' => 'Something went wrong on our side.', 'status' => 500],
            $answer->json(),
        );
        self::assertStringNotContainsString('1213', $answer->body);
        self::assertStringContainsString('1213', $logged);
    }

    public function testASignOutThatMeetsTwoDeadlocksRunsAgainAndEndsTheChain(): void
    {
        $pdo = $this->failing('UPDATE refresh_tokens SET revoked_at', self::DEADLOCK, 2);
        $statement = self::db()->query('SELECT id FROM users');
        self::assertNotFalse($statement);
        $userId = $statement->fetchColumn();
        self::assertIsString($userId);

        $this->chains($pdo)->end($this->token, $userId);

        self::assertSame(2, $pdo->refused);
        self::assertSame(0, self::number('SELECT COUNT(*) FROM refresh_tokens WHERE revoked_at IS NULL'));
    }

    public function testAnotherErrorIsNeverRunAgain(): void
    {
        $pdo = $this->failing('UPDATE refresh_tokens SET used_at', self::LOCK_WAIT, 1);

        try {
            $this->chains($pdo)->rotate($this->token);
            self::fail('The error should reach the caller.');
        } catch (PDOException $e) {
            self::assertSame(self::LOCK_WAIT, $e->errorInfo[1] ?? null);
        }

        self::assertSame(1, $pdo->refused);
        self::assertSame(0, self::number('SELECT COUNT(*) FROM refresh_tokens WHERE used_at IS NOT NULL'));
    }

    private function failing(string $statementStart, int $errorNumber, int $times): FailingPdo
    {
        return new FailingPdo(DatabaseSettings::fromEnvironment(), $statementStart, $errorNumber, $times);
    }

    private function chains(PDO $pdo): RefreshChains
    {
        $db = new Connection(static fn(): PDO => $pdo);

        return new RefreshChains($db, new RefreshTokens($db), $this->clock);
    }
}
