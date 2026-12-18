<?php

declare(strict_types=1);

namespace TraceXact\Security;

use flight\net\Request;
use TraceXact\Data\Users;
use TraceXact\Http\RequestBody;

/**
 * This class checks every request before any route runs.
 *
 * A body over the limit is turned away first. A route on the open list goes through. Any other
 * route needs a valid access token for an account that still exists.
 */
final readonly class Gate
{
    public const BODY_LIMIT = 8192;

    private const METHODS_WITH_BODY = ['POST', 'PUT', 'PATCH', 'DELETE'];

    public function __construct(
        private AccessTokens $tokens,
        private Users $users,
    ) {}

    public function check(Request $request, string $bodyStream): Passage
    {
        if ($request->length > self::BODY_LIMIT) {
            return Passage::refuse(413);
        }

        $path = parse_url($request->url, PHP_URL_PATH);

        if (!is_string($path)) {
            return Passage::refuse(401);
        }

        $user = null;

        if (!OpenRoutes::isOpen($request->method, $path)) {
            $userId = $this->tokens->userId(self::bearer());
            $user = $userId === null ? null : $this->users->find($userId);

            if ($user === null) {
                return Passage::refuse(401);
            }
        }

        if (in_array($request->method, self::METHODS_WITH_BODY, true)) {
            $body = RequestBody::read($bodyStream, self::BODY_LIMIT);

            if ($body === null) {
                return Passage::refuse(413);
            }

            // Flight reads the body from here. It never reads the stream a second time.
            $request->body = $body;
        }

        return Passage::through($user);
    }

    private static function bearer(): string
    {
        $header = Request::getHeader('Authorization');

        // RFC 9110 section 11.1 makes the scheme's name case-insensitive.
        return preg_match('/^Bearer ([A-Za-z0-9_.-]+)$/Di', $header, $match) === 1 ? $match[1] : '';
    }
}
