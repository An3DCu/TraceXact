<?php

declare(strict_types=1);

namespace TraceXact\Security;

use TraceXact\Http\Problem;
use TraceXact\Http\Refusal;
use TraceXact\Ids\UuidV7;
use TraceXact\Services\User;

/**
 * This class lets the staff and the admin through. Every staff route runs it before its own work.
 *
 * The gate has already wanted a live token (401). A write's Origin must be the shop's own (403).
 * The account must be staff or the admin (403). Each account's reads and writes have a window of
 * their own (429). Each check reveals no more than the one before it.
 */
final readonly class StaffOnly
{
    public function __construct(
        private SameOrigin $origin,
        private SignedIn $signedIn,
        private RateLimiter $limiter,
    ) {}

    /**
     * @throws Refusal The status is 403 or 429.
     */
    public function read(): User
    {
        return $this->allow(Limit::StaffRead);
    }

    /**
     * @throws Refusal The status is 403 or 429.
     */
    public function write(): User
    {
        if (!$this->origin->fromShop()) {
            throw new Refusal(403, Problem::NOT_FROM_SHOP);
        }

        return $this->allow(Limit::StaffWrite);
    }

    private function allow(Limit $limit): User
    {
        $user = $this->signedIn->user();

        if ($user->role !== User::STAFF && $user->role !== User::ADMIN) {
            throw new Refusal(403);
        }

        $wait = $this->limiter->take([[$limit, UuidV7::toText($user->id)]]);

        if ($wait > 0) {
            throw Refusal::tooMany($wait);
        }

        return $user;
    }
}
