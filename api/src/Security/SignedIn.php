<?php

declare(strict_types=1);

namespace TraceXact\Security;

use LogicException;
use TraceXact\Services\User;

/**
 * This class holds the account the gate let through for this request. Closed routes read it from
 * here.
 */
final class SignedIn
{
    private ?User $user = null;

    public function set(User $user): void
    {
        $this->user = $user;
    }

    public function user(): User
    {
        return $this->user ?? throw new LogicException('A closed route ran without a signed-in user.');
    }
}
