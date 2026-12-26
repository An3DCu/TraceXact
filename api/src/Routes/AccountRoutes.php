<?php

declare(strict_types=1);

namespace TraceXact\Routes;

use flight\Engine;
use OpenApi\Attributes as OA;
use TraceXact\Services\AccountRules;
use TraceXact\Services\Accounts;
use TraceXact\Services\EmailTaken;
use TraceXact\Services\User;
use TraceXact\Http\JsonBody;
use TraceXact\Http\Refusal;
use TraceXact\Http\Reply;
use TraceXact\Security\AdminWrites;
use TraceXact\Security\SignedIn;

/**
 * One route reads the signed-in user's own account. The other lets the admin make staff accounts.
 */
final readonly class AccountRoutes
{
    public function __construct(
        private Engine $app,
        private Accounts $accounts,
        private SignedIn $signedIn,
        private AdminWrites $adminWrites,
    ) {}

    public function register(): void
    {
        $this->app->route('GET /api/me', Reply::guarded($this->app, $this->me(...)));

        $this->app->route('POST /api/admin/staff', Reply::guarded($this->app, $this->addStaff(...)));
    }

    #[OA\Get(
        path: '/api/me',
        operationId: 'me',
        summary: 'This reads your own account.',
        security: [['accessToken' => []]],
        tags: ['Accounts'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'This is your own account.',
                content: new OA\JsonContent(ref: '#/components/schemas/Account'),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/SignInFirst'),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
    private function me(): void
    {
        // It takes no id. Each account only ever reads itself.
        Reply::json($this->app, 200, $this->signedIn->user()->toArray());
    }

    #[OA\Post(
        path: '/api/admin/staff',
        operationId: 'addStaff',
        summary: 'This makes a staff account.',
        description: "The Origin header must be the shop's own address.",
        security: [['accessToken' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/NewAccount'),
        ),
        tags: ['Accounts'],
        responses: [
            new OA\Response(
                response: 201,
                description: 'The staff account is made.',
                content: new OA\JsonContent(ref: '#/components/schemas/Account'),
            ),
            new OA\Response(response: 400, ref: '#/components/responses/FieldProblems'),
            new OA\Response(response: 401, ref: '#/components/responses/SignInFirst'),
            new OA\Response(response: 403, ref: '#/components/responses/AdminOnly'),
            new OA\Response(response: 409, ref: '#/components/responses/EmailTaken'),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 415, ref: '#/components/responses/NotJson'),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyTries'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
    private function addStaff(): void
    {
        $this->adminWrites->allow();
        $account = AccountRules::newAccount(JsonBody::fields($this->app->request()));

        try {
            $staff = $this->accounts->create($account, User::STAFF);
        } catch (EmailTaken) {
            throw new Refusal(409);
        }

        Reply::json($this->app, 201, $staff->toArray());
    }
}
