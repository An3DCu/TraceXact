<?php

declare(strict_types=1);

namespace TraceXact\Security;

use SensitiveParameter;

/**
 * This class makes tokens nobody can guess. A token is 32 random bytes in Base64url without padding.
 * The database only gets its SHA-256 hash.
 */
final class RandomToken
{
    public static function make(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    /**
     * This method says whether a text could be a token at all.
     */
    public static function hasShape(#[SensitiveParameter] string $text): bool
    {
        return preg_match('/^[A-Za-z0-9_-]{43}$/D', $text) === 1;
    }

    public static function hash(#[SensitiveParameter] string $token): string
    {
        return hash('sha256', $token, true);
    }
}
