<?php

declare(strict_types=1);

namespace TraceXact\Security;

use SensitiveParameter;

/**
 * This class hashes passwords with Argon2id at OWASP's 19 MiB and 2 passes.
 */
final class Passwords
{
    /** @var array{memory_cost: int, time_cost: int, threads: int} */
    public const OPTIONS = ['memory_cost' => 19_456, 'time_cost' => 2, 'threads' => 1];

    /**
     * This hash has the same settings as every stored one. Its password was random and was never
     * kept. Checking an unknown email against it takes as long as checking a known one.
     */
    public const STAND_IN = '$argon2id$v=19$m=19456,t=2,p=1$WFU0RmFlWHVNakFIdS5scw'
        . '$s8js2dK+qERRVnyZOu+2kGuoLb/4dL9kqLxgCA8NqH4';

    public static function hash(#[SensitiveParameter] string $password): string
    {
        return password_hash($password, PASSWORD_ARGON2ID, self::OPTIONS);
    }

    /**
     * @param ?string $hash It's null when no account has the email.
     */
    public static function verify(#[SensitiveParameter] string $password, ?string $hash): bool
    {
        if ($hash === null) {
            password_verify($password, self::STAND_IN);

            return false;
        }

        return password_verify($password, $hash);
    }
}
