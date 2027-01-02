<?php

declare(strict_types=1);

namespace TraceXact\Routes;

use Closure;
use flight\Engine;
use OpenApi\Attributes as OA;
use TraceXact\Services\AccountRules;
use TraceXact\Services\Accounts;
use TraceXact\Services\CantComeBack;
use TraceXact\Services\EmailTaken;
use TraceXact\Services\User;
use TraceXact\Http\JsonBody;
use TraceXact\Http\Refusal;
use TraceXact\Http\Reply;
use TraceXact\Security\RoleGuard;
use TraceXact\Security\SignedIn;

/**
 * This class holds the route of the signed-in user's own account. Its other routes let the admin
 * manage the staff. No request field sets a role.
 */
final readonly class AccountRoutes
{
    public function __construct(
        private Engine $app,
        private Accounts $accounts,
        private SignedIn $signedIn,
        private RoleGuard $guard,
    ) {}

    public function register(): void
    {
        /** @var array<string, Closure> $routes */
        $routes = [
            'GET /api/me' => $this->me(...),
            'GET /api/admin/staff' => $this->listStaff(...),
            'POST /api/admin/staff' => $this->addStaff(...),
            'POST /api/admin/staff/former' => $this->bringBack(...),
            'DELETE /api/admin/staff/@id' => $this->removeStaff(...),
        ];

        foreach ($routes as $route => $handler) {
            $this->app->route($route, Reply::guarded($this->app, $handler));
        }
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

    #[OA\Get(
        path: '/api/admin/staff',
        operationId: 'listStaffAccounts',
        summary: 'This lists the staff accounts.',
        security: [['accessToken' => []]],
        tags: ['Accounts'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'These are the staff accounts by name.',
                content: new OA\JsonContent(ref: '#/components/schemas/StaffAccounts'),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/SignInFirst'),
            new OA\Response(response: 403, ref: '#/components/responses/WrongRole'),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyTries'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
    private function listStaff(): void
    {
        $this->guard->adminRead();
        $staff = $this->accounts->staff();
        Reply::json($this->app, 200, ['items' => array_map(static fn(User $user): array => $user->toArray(), $staff)]);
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
        $this->guard->adminWrite();
        $account = AccountRules::newAccount(JsonBody::fields($this->app->request()));

        try {
            $staff = $this->accounts->create($account, User::STAFF);
        } catch (EmailTaken) {
            throw new Refusal(409);
        }

        Reply::json($this->app, 201, $staff->toArray());
    }

    #[OA\Post(
        path: '/api/admin/staff/former',
        operationId: 'bringBackStaff',
        summary: 'This brings a person back to the staff.',
        description: "The Origin header must be the shop's own address.",
        security: [['accessToken' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/FormerStaffEmail'),
        ),
        tags: ['Accounts'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'The person is on the staff again.',
                content: new OA\JsonContent(ref: '#/components/schemas/Account'),
            ),
            new OA\Response(response: 400, ref: '#/components/responses/FieldProblems'),
            new OA\Response(response: 401, ref: '#/components/responses/SignInFirst'),
            new OA\Response(response: 403, ref: '#/components/responses/AdminOnly'),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 415, ref: '#/components/responses/NotJson'),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyTries'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
    private function bringBack(): void
    {
        $this->guard->adminWrite();
        $email = AccountRules::formerStaffEmail(JsonBody::fields($this->app->request()));

        try {
            $staff = $this->accounts->bringBack($email);
        } catch (CantComeBack $e) {
            throw AccountRules::cantComeBack($e->isOnStaff);
        }

        Reply::json($this->app, 200, $staff->toArray());
    }

    #[OA\Delete(
        path: '/api/admin/staff/{id}',
        operationId: 'removeStaff',
        summary: 'This takes a person off the staff.',
        description: "The Origin header must be the shop's own address.",
        security: [['accessToken' => []]],
        tags: ['Accounts'],
        parameters: [
            new OA\PathParameter(name: 'id', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(response: 204, description: 'The person is a customer now.'),
            new OA\Response(response: 401, ref: '#/components/responses/SignInFirst'),
            new OA\Response(response: 403, ref: '#/components/responses/AdminOnly'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyTries'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
    private function removeStaff(string $id): void
    {
        $this->guard->adminWrite();

        $bytes = PathId::bytes($id);

        if (!$this->accounts->removeFromStaff($bytes)) {
            throw new Refusal(404);
        }

        $this->app->response()->status(204);
    }
}
