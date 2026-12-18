<?php

declare(strict_types=1);

namespace TraceXact\Http;

use SensitiveParameter;
use TraceXact\Security\RefreshChains;

/**
 * This class writes the two sign-in cookies.
 *
 * The refresh cookie is HttpOnly and only goes to /api/auth. The page can read the CSRF cookie.
 * Both are SameSite=Strict. Both are Secure when the shop's address is HTTPS.
 */
final readonly class Cookies
{
    public const REFRESH = 'tx_refresh';
    public const CSRF = 'tx_csrf';

    private const REFRESH_PATH = '/api/auth';
    private const CSRF_PATH = '/';

    public function __construct(
        private bool $secure,
    ) {}

    /**
     * @return list<string> It holds one Set-Cookie value per cookie.
     */
    public function signIn(#[SensitiveParameter] string $refreshToken, #[SensitiveParameter] string $csrfToken): array
    {
        return [
            $this->line(self::REFRESH, $refreshToken, RefreshChains::LIFETIME_SECONDS, self::REFRESH_PATH, true),
            $this->line(self::CSRF, $csrfToken, RefreshChains::LIFETIME_SECONDS, self::CSRF_PATH, false),
        ];
    }

    /**
     * @return list<string>
     */
    public function clear(): array
    {
        return [
            $this->line(self::REFRESH, '', 0, self::REFRESH_PATH, true),
            $this->line(self::CSRF, '', 0, self::CSRF_PATH, false),
        ];
    }

    /**
     * This method makes a new CSRF token of 32 random bytes in Base64url.
     */
    public static function newCsrfToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    private function line(string $name, string $value, int $maxAge, string $path, bool $httpOnly): string
    {
        $parts = ["{$name}={$value}", "Max-Age={$maxAge}", "Path={$path}"];

        if ($httpOnly) {
            $parts[] = 'HttpOnly';
        }

        $parts[] = 'SameSite=Strict';

        if ($this->secure) {
            $parts[] = 'Secure';
        }

        return implode('; ', $parts);
    }
}
