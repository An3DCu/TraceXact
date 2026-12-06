<?php

declare(strict_types=1);

namespace TraceXact\Services;

use SensitiveParameter;

/**
 * A new account and the refresh token that starts its first chain.
 */
final readonly class Registration
{
    public function __construct(
        public User $user,
        #[SensitiveParameter]
        public string $refreshToken,
    ) {}
}
