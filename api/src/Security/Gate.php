<?php

declare(strict_types=1);

namespace TraceXact\Security;

use flight\net\Request;
use TraceXact\Http\RequestBody;

/**
 * Checks every request before any route runs.
 *
 * A body over the limit is turned away first. Then a route off the open list needs a
 * signed-in user.
 */
final class Gate
{
    public const BODY_LIMIT = 8192;

    private const METHODS_WITH_BODY = ['POST', 'PUT', 'PATCH', 'DELETE'];

    /**
     * @return ?int The status to refuse with. Null lets the request through.
     */
    public static function check(Request $request, string $bodyStream): ?int
    {
        if ($request->length > self::BODY_LIMIT) {
            return 413;
        }

        $path = parse_url($request->url, PHP_URL_PATH);

        if (!is_string($path) || !OpenRoutes::isOpen($request->method, $path)) {
            return 401;
        }

        if (in_array($request->method, self::METHODS_WITH_BODY, true)) {
            $body = RequestBody::read($bodyStream, self::BODY_LIMIT);

            if ($body === null) {
                return 413;
            }

            // Flight reads the body from here. It never reads the stream a second time.
            $request->body = $body;
        }

        return null;
    }
}
