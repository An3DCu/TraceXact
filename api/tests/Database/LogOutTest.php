<?php

declare(strict_types=1);

namespace TraceXact\Tests\Database;

use TraceXact\Tests\Support\Answer;

final class LogOutTest extends RouteTestCase
{
    public function testLogOutEndsTheChainAndClearsBothCookies(): void
    {
        $signIn = $this->register();
        $cookies = self::cookies($signIn);

        $answer = $this->logOut($cookies, self::accessToken($signIn));

        self::assertSame(204, $answer->status);
        self::assertSame('', $answer->body);
        self::assertSame([
            'tx_refresh=; Max-Age=0; Path=/api/auth; HttpOnly; SameSite=Strict',
            'tx_csrf=; Max-Age=0; Path=/; SameSite=Strict',
        ], $answer->headers['Set-Cookie']);
        self::assertSame(401, $this->refresh($cookies)->status);
    }

    public function testLogOutLeavesTheOtherBrowsersChain(): void
    {
        $phone = $this->register();
        $laptop = self::cookies($this->post('/api/auth/login', [
            'email' => 'casey@example.test',
            'password' => 'correct horse',
        ]));

        $this->logOut(self::cookies($phone), self::accessToken($phone));

        self::assertSame(200, $this->refresh($laptop)->status);
    }

    public function testWithoutTheRefreshCookieLogOutStillClearsBoth(): void
    {
        $signIn = $this->register();
        $cookies = ['tx_csrf' => self::cookies($signIn)['tx_csrf']];

        $answer = $this->logOut($cookies, self::accessToken($signIn));

        self::assertSame(204, $answer->status);
        self::assertSame(['tx_refresh' => '', 'tx_csrf' => ''], self::cookies($answer));
    }

    public function testLogOutNeedsAnAccessToken(): void
    {
        $cookies = self::cookies($this->register());

        $answer = $this->send('POST', '/api/auth/logout', self::fromPage($cookies), cookies: $cookies);

        self::assertSame(401, $answer->status);
        self::assertSame(200, $this->refresh($cookies)->status);
    }

    public function testLogOutNeedsTheCsrfToken(): void
    {
        $signIn = $this->register();
        $cookies = self::cookies($signIn);
        $headers = ['X-CSRF-Token' => 'guess'] + self::fromPage($cookies, self::accessToken($signIn));

        self::assertSame(403, $this->send('POST', '/api/auth/logout', $headers, cookies: $cookies)->status);
        self::assertSame(200, $this->refresh($cookies)->status);
    }

    public function testNobodyCanEndAnotherAccountsChain(): void
    {
        $casey = self::cookies($this->register('casey@example.test'));
        $robin = $this->register('robin@example.test');

        // Robin sends Casey's refresh cookie with Robin's own access token.
        $this->logOut(['tx_refresh' => $casey['tx_refresh']] + self::cookies($robin), self::accessToken($robin));

        self::assertSame(200, $this->refresh($casey)->status);
    }

    /**
     * @param array<string, string> $cookies
     */
    private function logOut(array $cookies, string $accessToken): Answer
    {
        return $this->send('POST', '/api/auth/logout', self::fromPage($cookies, $accessToken), cookies: $cookies);
    }

    /**
     * @param array<string, string> $cookies
     */
    private function refresh(array $cookies): Answer
    {
        return $this->send('POST', '/api/auth/refresh', self::fromPage($cookies), cookies: $cookies);
    }
}
