<?php

declare(strict_types=1);

namespace TraceXact\Http;

use flight\Engine;

/**
 * Sends an error as RFC 9457 problem details.
 *
 * An answer names what went wrong and never repeats what was sent.
 */
final class Problem
{
    /** @var array<int, string> */
    public const TITLES = [
        400 => 'Some fields need a second look.',
        401 => 'Sign in first.',
        403 => "Your account can't do that.",
        404 => "There's nothing here.",
        405 => "This address doesn't take that method.",
        413 => 'The request is too large.',
        415 => 'Send the body as JSON.',
        500 => 'Something went wrong on our side.',
    ];

    /** This is the title for a 400 whose body didn't parse. */
    public const NOT_JSON = "The body isn't valid JSON.";

    /**
     * @param list<array{field: string, code: string, detail: string}> $problems
     * @param ?array<string, string> $debug Only sent when APP_DEBUG is 1.
     */
    public static function send(
        Engine $app,
        int $status,
        array $problems = [],
        ?array $debug = null,
        ?string $title = null,
    ): void {
        $body = [
            'type' => 'about:blank',
            'title' => $title ?? self::TITLES[$status] ?? self::TITLES[500],
            'status' => $status,
        ];

        if ($problems !== []) {
            $body['problems'] = $problems;
        }

        if ($debug !== null) {
            $body['debug'] = $debug;
        }

        $response = $app->response()->clearBody();
        $response->status($status);
        $response
            ->header('Content-Type', 'application/problem+json')
            ->write(json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))
            ->send();
    }
}
