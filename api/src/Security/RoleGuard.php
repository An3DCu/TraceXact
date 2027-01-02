<?php

declare(strict_types=1);

namespace TraceXact\Security;

use TraceXact\Http\Problem;
use TraceXact\Http\Refusal;
use TraceXact\Ids\UuidV7;
use TraceXact\Services\User;

/**
 * This class lets the staff or the admin through. Every staff route and every admin route runs it
 * before its own work.
 *
 * The gate has already wanted a live token (401). A write's Origin must be the shop's own (403). A
 * browser sends none with a read from the shop's own page. The account must have the role (403).
 * Each account's reads and writes have windows of their own (429). Each check reveals no more than
 * the one before it.
 */
final readonly class RoleGuard
{
    public function __construct(
        private SameOrigin $origin,
        private SignedIn $signedIn,
        private RateLimiter $limiter,
    ) {}

    /**
     * @throws Refusal The status is 403 or 429.
     */
    public function staffRead(): User
    {
        return $this->allow([User::STAFF, User::ADMIN], Limit::StaffRead);
    }

    /**
     * @throws Refusal The status is 403 or 429.
     */
    public function staffWrite(): User
    {
        $this->fromShop();

        return $this->allow([User::STAFF, User::ADMIN], Limit::StaffWrite);
    }

    /**
     * This read counts in the same window as the account's reads of the staff's routes.
     *
     * @throws Refusal The status is 403 or 429.
     */
    public function adminRead(): User
    {
        return $this->allow([User::ADMIN], Limit::StaffRead);
    }

    /**
     * @throws Refusal The status is 403 or 429.
     */
    public function adminWrite(): User
    {
        $this->fromShop();

        return $this->allow([User::ADMIN], Limit::AdminWrite);
    }

    private function fromShop(): void
    {
        if (!$this->origin->fromShop()) {
            throw new Refusal(403, Problem::NOT_FROM_SHOP);
        }
    }

    /**
     * @param list<string> $roles
     */
    private function allow(array $roles, Limit $limit): User
    {
        $user = $this->signedIn->user();

        if (!in_array($user->role, $roles, true)) {
            throw new Refusal(403);
        }

        $wait = $this->limiter->take([[$limit, UuidV7::toText($user->id)]]);

        if ($wait > 0) {
            throw Refusal::tooMany($wait);
        }

        return $user;
    }
}
