<?php

declare(strict_types=1);

namespace TraceXact\Routes;

use flight\Engine;
use OpenApi\Attributes as OA;
use TraceXact\Services\AccountRules;
use TraceXact\Services\Accounts;
use TraceXact\Services\EmailTaken;
use TraceXact\Services\User;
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

    #[OA\Post(
        path: '/api/auth/register',
        operationId: 'register',
        description: "The Origin header must be the shop's own address.",
        summary: 'This makes a customer account and signs it in.',
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/NewAccount'),
        ),
        tags: ['Sign-in'],
        responses: [
            new OA\Response(
                response: 201,
                description: 'The account is made and signed in.',
                headers: [new OA\Header(header: 'Set-Cookie', schema: new OA\Schema(type: 'string'))],
                content: new OA\JsonContent(ref: '#/components/schemas/SignedIn'),
            ),
            new OA\Response(response: 400, ref: '#/components/responses/FieldProblems'),
            new OA\Response(response: 403, ref: '#/components/responses/NotFromShop'),
            new OA\Response(response: 409, ref: '#/components/responses/EmailTaken'),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 415, ref: '#/components/responses/NotJson'),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyTries'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
    private function signUp(): void
    {
        $this->fromShop(false);
        $account = AccountRules::newAccount(JsonBody::fields($this->app->request()));

        $address = $this->address();
        $this->limit([[Limit::RegisterHour, $address], [Limit::RegisterDay, $address]]);

        try {
            $registration = $this->accounts->register($account);
        } catch (EmailTaken) {
            throw new Refusal(409);
        }

        $this->signIn($registration->user->id, $registration->refreshToken, 201);
    }

    #[OA\Post(
        path: '/api/auth/login',
        operationId: 'logIn',
        description: "The Origin header must be the shop's own address.",
        summary: 'This signs in with an email and a password.',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/LogIn')),
        tags: ['Sign-in'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'The account is signed in.',
                headers: [new OA\Header(header: 'Set-Cookie', schema: new OA\Schema(type: 'string'))],
                content: new OA\JsonContent(ref: '#/components/schemas/SignedIn'),
            ),
            new OA\Response(response: 400, ref: '#/components/responses/FieldProblems'),
            new OA\Response(response: 401, ref: '#/components/responses/WrongLogIn'),
            new OA\Response(response: 403, ref: '#/components/responses/NotFromShop'),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 415, ref: '#/components/responses/NotJson'),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyTries'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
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

    #[OA\Post(
        path: '/api/auth/refresh',
        operationId: 'refresh',
        description: "The Origin header must be the shop's own address. A refresh token works once."
            . ' A used one that comes back within 10 seconds gets a new token.'
            . ' Later, it ends every token in its chain. A refresh with an unused token ends the chain'
            . "'s unused tokens made more than 10 seconds before it.",
        summary: 'This swaps the refresh cookie for a new access token.',
        tags: ['Sign-in'],
        parameters: [
            new OA\CookieParameter(name: 'tx_refresh', required: true, schema: new OA\Schema(type: 'string')),
            new OA\CookieParameter(name: 'tx_csrf', required: true, schema: new OA\Schema(type: 'string')),
            new OA\HeaderParameter(name: 'X-CSRF-Token', required: true, schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'The browser got a new access token.',
                headers: [new OA\Header(header: 'Set-Cookie', schema: new OA\Schema(type: 'string'))],
                content: new OA\JsonContent(ref: '#/components/schemas/SignedIn'),
            ),
            new OA\Response(
                response: 401,
                description: 'Sign in first.',
                headers: [new OA\Header(header: 'Set-Cookie', schema: new OA\Schema(type: 'string'))],
                content: new OA\MediaType(
                    mediaType: 'application/problem+json',
                    schema: new OA\Schema(ref: '#/components/schemas/Problem'),
                ),
            ),
            new OA\Response(response: 403, ref: '#/components/responses/NotFromShop'),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyTries'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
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

    #[OA\Post(
        path: '/api/auth/logout',
        operationId: 'logOut',
        description: "The Origin header must be the shop's own address.",
        summary: "This ends the browser's sign-in.",
        security: [['accessToken' => []]],
        tags: ['Sign-in'],
        parameters: [
            new OA\CookieParameter(name: 'tx_refresh', required: false, schema: new OA\Schema(type: 'string')),
            new OA\CookieParameter(name: 'tx_csrf', required: true, schema: new OA\Schema(type: 'string')),
            new OA\HeaderParameter(name: 'X-CSRF-Token', required: true, schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(
                response: 204,
                description: 'The browser is signed out.',
                headers: [new OA\Header(header: 'Set-Cookie', schema: new OA\Schema(type: 'string'))],
            ),
            new OA\Response(response: 401, ref: '#/components/responses/SignInFirst'),
            new OA\Response(response: 403, ref: '#/components/responses/NotFromShop'),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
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
     * This method answers with a new access token. It sets both cookies.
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
     * @throws Refusal The status is 403 when the request came from somewhere else.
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
     * @throws Refusal The status is 429. The refusal carries the wait.
     */
    private function limit(array $tries): void
    {
        $wait = $this->limiter->take($tries);

        if ($wait > 0) {
            throw Refusal::tooMany($wait);
        }
    }

    /**
     * This method returns the connection's own address. Forwarded headers are never read.
     */
    private function address(): string
    {
        return $this->app->request()->ip;
    }
}
