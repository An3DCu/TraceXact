<?php

declare(strict_types=1);

namespace TraceXact\Tests\Database;

use TraceXact\Tests\Support\Answer;

final class RefreshTest extends RouteTestCase
{
    /** @var array<string, string> */
    private array $cookies;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cookies = self::cookies($this->register());
    }

    public function testARefreshGivesANewTokenAndNewCookies(): void
    {
        $answer = $this->refresh($this->cookies);

        self::assertSame(200, $answer->status);
        self::assertSame(900, $answer->json()['expires_in']);

        $next = self::cookies($answer);
        self::assertNotSame($this->cookies['tx_refresh'], $next['tx_refresh']);
        self::assertNotSame($this->cookies['tx_csrf'], $next['tx_csrf']);

        $me = $this->send('GET', '/api/me', ['Authorization' => 'Bearer ' . self::accessToken($answer)]);
        self::assertSame(200, $me->status);
    }

    public function testOnlyTheTokensSha256IsStored(): void
    {
        $hashes = self::column('SELECT HEX(token_hash) FROM refresh_tokens');

        self::assertSame([strtoupper(hash('sha256', $this->cookies['tx_refresh']))], $hashes);
    }

    public function testTheNextTokenWorksAndTheChainGoesOn(): void
    {
        $second = self::cookies($this->refresh($this->cookies));
        $third = $this->refresh($second);

        self::assertSame(200, $third->status);
        self::assertSame(1, self::number('SELECT COUNT(DISTINCT family_id) FROM refresh_tokens'));
    }

    public function testAnOldTokenThatComesBackEndsTheWholeChain(): void
    {
        $next = self::cookies($this->refresh($this->cookies));

        // Someone kept a copy of the first token.
        $replay = $this->refresh($this->cookies);
        $afterwards = $this->refresh($next);

        self::assertSame(401, $replay->status);
        self::assertSame('Sign in first.', $replay->json()['title']);
        self::assertSame(401, $afterwards->status);
        self::assertSame(0, self::number('SELECT COUNT(*) FROM refresh_tokens WHERE revoked_at IS NULL'));
    }

    public function testAnEndedChainLeavesOtherChainsAlone(): void
    {
        $other = self::cookies($this->post('/api/auth/login', [
            'email' => 'casey@example.test',
            'password' => 'correct horse',
        ]));
        $this->refresh($this->cookies);
        $this->refresh($this->cookies);

        self::assertSame(200, $this->refresh($other)->status);
    }

    public function testATokenLasts30Days(): void
    {
        // 30 days are 2,592,000 seconds. One millisecond short of that it still works.
        $this->clock->advance(2_592_000 - 0.001);
        self::assertSame(200, $this->refresh($this->cookies)->status);
    }

    public function testATokenEndsAfter30Days(): void
    {
        $this->clock->advance(2_592_000);

        self::assertSame(401, $this->refresh($this->cookies)->status);
    }

    public function testEachRefreshGivesTheNextToken30DaysMore(): void
    {
        $this->clock->advance(86_400);
        $this->refresh($this->cookies);

        $expires = self::column('SELECT expires_at FROM refresh_tokens WHERE used_at IS NULL');

        // The fake clock started at 2030-01-01 12:00. The refresh came a day later. 30 days after
        // that is 2030-02-01 12:00.
        self::assertSame(['2030-02-01 12:00:00.000'], $expires);
    }

    public function testAMadeUpTokenGets401AndBothCookiesAreCleared(): void
    {
        $answer = $this->refresh(['tx_refresh' => str_repeat('A', 43)] + $this->cookies);

        self::assertSame(401, $answer->status);
        self::assertSame([
            'tx_refresh=; Max-Age=0; Path=/api/auth; HttpOnly; SameSite=Strict',
            'tx_csrf=; Max-Age=0; Path=/; SameSite=Strict',
        ], $answer->headers['Set-Cookie']);
    }

    public function testAnEndedChainsTokenClearsBothCookiesToo(): void
    {
        $this->refresh($this->cookies);

        $replay = $this->refresh($this->cookies);

        self::assertSame(['tx_refresh' => '', 'tx_csrf' => ''], self::cookies($replay));
    }

    public function testWithoutTheCookieARefreshGets401(): void
    {
        $answer = $this->refresh(['tx_csrf' => $this->cookies['tx_csrf']]);

        self::assertSame(401, $answer->status);
    }

    public function testAWrongCsrfTokenChangesNothing(): void
    {
        $answer = $this->send(
            'POST',
            '/api/auth/refresh',
            ['Origin' => 'http://localhost:8080', 'X-CSRF-Token' => 'guess'],
            cookies: $this->cookies,
        );

        self::assertSame(403, $answer->status);
        self::assertSame(0, self::number('SELECT COUNT(*) FROM refresh_tokens WHERE used_at IS NOT NULL'));
        self::assertSame(200, $this->refresh($this->cookies)->status);
    }

    /**
     * @param array<string, string> $cookies
     */
    private function refresh(array $cookies): Answer
    {
        return $this->send('POST', '/api/auth/refresh', self::fromPage($cookies), cookies: $cookies);
    }
}
