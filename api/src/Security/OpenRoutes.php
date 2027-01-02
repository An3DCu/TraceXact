<?php

declare(strict_types=1);

namespace TraceXact\Security;

/**
 * These are the only routes a stranger can reach. Every other route needs a signed-in user.
 *
 * Each entry is one method and one full path. Nothing matches a prefix.
 */
final class OpenRoutes
{
    /** @var list<string> */
    public const LIST = [
        'GET /api/health',
        'POST /api/auth/register',
        'POST /api/auth/login',
        'POST /api/auth/refresh',
        'POST /api/auth/forgot-password',
        'POST /api/auth/reset-password',
        'GET /api/catalog',
        'GET /api/portfolio',
        'GET /api/team',
        'GET /api/about',
        'POST /api/payments/webhook',
    ];

    public static function isOpen(string $method, string $path): bool
    {
        return in_array($method . ' ' . $path, self::LIST, true);
    }
}
