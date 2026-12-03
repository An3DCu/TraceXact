<?php

declare(strict_types=1);

namespace TraceXact\Routes;

use flight\Engine;
use TraceXact\Accounts\AccountRules;
use TraceXact\Accounts\Accounts;
use TraceXact\Accounts\EmailTaken;
use TraceXact\Accounts\User;
use TraceXact\Http\JsonBody;
use TraceXact\Http\Refusal;
use TraceXact\Http\Reply;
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
    ) {}

    public function register(): void
    {
        // It takes no id. Each account only ever reads itself.
        $this->app->route('GET /api/me', Reply::guarded($this->app, function (): void {
            Reply::json($this->app, 200, $this->signedIn->user()->toArray());
        }));

        $this->app->route('POST /api/admin/staff', Reply::guarded($this->app, $this->addStaff(...)));
    }

    private function addStaff(): void
    {
        if ($this->signedIn->user()->role !== User::ADMIN) {
            throw new Refusal(403);
        }

        $account = AccountRules::newAccount(JsonBody::fields($this->app->request()));

        try {
            $staff = $this->accounts->create($account, User::STAFF);
        } catch (EmailTaken) {
            throw new Refusal(409);
        }

        Reply::json($this->app, 201, $staff->toArray());
    }
}
