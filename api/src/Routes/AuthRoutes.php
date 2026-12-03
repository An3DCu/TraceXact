<?php

declare(strict_types=1);

namespace TraceXact\Routes;

use flight\Engine;
use TraceXact\Accounts\AccountRules;
use TraceXact\Accounts\Accounts;
use TraceXact\Accounts\EmailTaken;
use TraceXact\Accounts\User;
use TraceXact\Http\Cookies;
use TraceXact\Http\JsonBody;
use TraceXact\Http\Problem;
use TraceXact\Http\Refusal;
use TraceXact\Http\Reply;
use TraceXact\Security\AccessTokens;
use TraceXact\Security\Limit;
use TraceXact\Security\RateLimiter;
use TraceXact\Security\RefreshChains;
use TraceXact\Security\SameOrigin;
use TraceXact\Security\SignedIn;

/**
 * These routes register, log in, refresh and log out.
 *
 * All four need the shop's own Origin. Refresh and log out also need the CSRF token.
 */
final readonly class AuthRoutes
{
    public function __construct(
        private Engine $app,
        private Accounts $accounts,
        private AccessTokens $tokens,
        private RefreshChains $chains,
        private RateLimiter $limiter,
        private SameOrigin $origin,
        private Cookies $cookies,
        private SignedIn $signedIn,
    ) {}

    public function register(): void
    {
        $this->app->route('POST /api/auth/register', Reply::guarded($this->app, $this->signUp(...)));
        $this->app->route('POST /api/auth/login', Reply::guarded($this->app, $this->logIn(...)));
        $this->app->route('POST /api/auth/refresh', Reply::guarded($this->app, $this->refresh(...)));
        $this->app->route('POST /api/auth/logout', Reply::guarded($this->app, $this->logOut(...)));
    }

    private function signUp(): void
    {
        $this->fromShop(false);
        $account = AccountRules::newAccount(JsonBody::fields($this->app->request()));

        $address = $this->address();
        $this->limit([[Limit::RegisterHour, $address], [Limit::RegisterDay, $address]]);

        try {
            $user = $this->accounts->create($account, User::CUSTOMER);
        } catch (EmailTaken) {
            throw new Refusal(409);
        }

        $this->signIn($user->id, $this->chains->start($user->id), 201);
    }

    private function logIn(): void
    {
        $this->fromShop(false);
        $fields = AccountRules::logIn(JsonBody::fields($this->app->request()));

        $address = $this->address();
        $this->limit([
            [Limit::LogInMinute, $address],
            [Limit::LogInHour, $address],
            [Limit::LogInEmail, $fields['email']],
        ]);

        $user = $this->accounts->logIn($fields['email'], $fields['password'])
            ?? throw new Refusal(401, Problem::WRONG_LOG_IN);

        $this->signIn($user->id, $this->chains->start($user->id), 200);
    }

    private function refresh(): void
    {
        $this->fromShop(true);
        $this->limit([[Limit::Refresh, $this->address()]]);

        $token = $this->app->request()->cookies[Cookies::REFRESH] ?? null;
        $rotation = is_string($token) ? $this->chains->rotate($token) : null;

        if ($rotation === null) {
            // A dead token never works again. The browser drops it and the CSRF cookie with it.
            throw new Refusal(401, headers: ['Set-Cookie' => $this->cookies->clear()]);
        }

        $this->signIn($rotation->userId, $rotation->token, 200);
    }

    private function logOut(): void
    {
        $this->fromShop(true);

        $token = $this->app->request()->cookies[Cookies::REFRESH] ?? null;

        if (is_string($token)) {
            $this->chains->end($token, $this->signedIn->user()->id);
        }

        $response = $this->app->response();
        $response->status(204);
        $response->header(['Set-Cookie' => $this->cookies->clear()]);
    }

    /**
     * Answers with a new access token and sets both cookies.
     */
    private function signIn(string $userId, string $refreshToken, int $status): void
    {
        $this->app->response()->header([
            'Set-Cookie' => $this->cookies->signIn($refreshToken, Cookies::newCsrfToken()),
        ]);

        Reply::json($this->app, $status, [
            'access_token' => $this->tokens->issue($userId),
            'expires_in' => AccessTokens::LIFETIME_SECONDS,
        ]);
    }

    /**
     * @throws Refusal 403 when the request came from somewhere else.
     */
    private function fromShop(bool $withCsrf): void
    {
        if (!$this->origin->fromShop() || ($withCsrf && !$this->origin->csrfMatches($this->app->request()))) {
            throw new Refusal(403, Problem::NOT_FROM_SHOP);
        }
    }

    /**
     * @param list<array{Limit, string}> $tries
     *
     * @throws Refusal 429 with the wait.
     */
    private function limit(array $tries): void
    {
        $wait = $this->limiter->take($tries);

        if ($wait > 0) {
            throw Refusal::tooMany($wait);
        }
    }

    /**
     * The connection's own address. Forwarded headers are never read.
     */
    private function address(): string
    {
        return $this->app->request()->ip;
    }
}
