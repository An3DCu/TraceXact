<?php

declare(strict_types=1);

namespace TraceXact\Security;

use flight\net\Request;
use TraceXact\Http\Cookies;

/**
 * This class checks that a request about sign-in came from the shop's own pages.
 */
final readonly class SameOrigin
{
    public const CSRF_HEADER = 'X-CSRF-Token';

    public function __construct(
        private string $appOrigin,
    ) {}

    /**
     * The browser sets Origin itself. A page on another site can't make it say the shop's address.
     */
    public function fromShop(): bool
    {
        return Request::getHeader('Origin') === $this->appOrigin;
    }

    /**
     * The CSRF cookie and the header must hold the same value. Only the shop's own pages can
     * read the cookie to copy it into the header.
     */
    public function csrfMatches(Request $request): bool
    {
        $cookie = $request->cookies[Cookies::CSRF] ?? null;
        $header = Request::getHeader(self::CSRF_HEADER);

        return is_string($cookie) && $cookie !== '' && $header !== '' && hash_equals($cookie, $header);
    }
}
