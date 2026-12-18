<?php

declare(strict_types=1);

namespace TraceXact\Security;

use TraceXact\Http\Problem;
use TraceXact\Http\Refusal;
use TraceXact\Ids\UuidV7;
use TraceXact\Services\User;

/**
 * This class lets an admin's write through. Every admin route runs this before its own work.
 *
 * The gate has already wanted a live token (401). The Origin must be the shop's own (403). The
 * account must be the admin (403). The admin's writes share one window (429). Each check reveals
 * no more than the one before it.
 */
final readonly class AdminWrites
{
    public function __construct(
        private SameOrigin $origin,
        private SignedIn $signedIn,
        private RateLimiter $limiter,
    ) {}

    /**
     * @throws Refusal The status is 403 or 429.
     */
    public function allow(): void
    {
        if (!$this->origin->fromShop()) {
            throw new Refusal(403, Problem::NOT_FROM_SHOP);
        }

        $user = $this->signedIn->user();

        if ($user->role !== User::ADMIN) {
            throw new Refusal(403);
        }

        $wait = $this->limiter->take([[Limit::AdminWrite, UuidV7::toText($user->id)]]);

        if ($wait > 0) {
            throw Refusal::tooMany($wait);
        }
    }
}
