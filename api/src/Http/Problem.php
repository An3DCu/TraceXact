<?php

declare(strict_types=1);

namespace TraceXact\Http;

use flight\Engine;

/**
 * This class sends an error as RFC 9457 problem details.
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
        409 => "That email can't be used.",
        413 => 'The request is too large.',
        415 => 'Send the body as JSON.',
        429 => 'Too many tries.',
        500 => 'Something went wrong on our side.',
    ];

    /** This is the title for a 400 whose body didn't parse. */
    public const NOT_JSON = "The body isn't valid JSON.";

    /** This is the title for a 400 whose body is a JSON list, text or number. */
    public const NOT_AN_OBJECT = 'Send the fields as a JSON object.';

    /** Log in answers this for a wrong password and for an unknown email alike. */
    public const WRONG_LOG_IN = 'Wrong email or password.';

    /** Checkout answers this with a 400 for a cart without a line. */
    public const CART_EMPTY = 'Your cart is empty.';

    /** Checkout answers this with a 503 when the provider opens no page. */
    public const NO_PAYMENT_PAGE = "The payment page can't be opened. Try again in a moment.";

    /** A payment that can't go through any more gets a 409 with this. */
    public const PAYMENT_OVER = 'This payment is over.';

    /** A step that isn't the order's next one gets a 409 with this. */
    public const ANOTHER_STEP = 'This order is at another step now.';

    /** The webhook answers this with a 400. */
    public const BAD_SIGNATURE = "The signature doesn't match.";

    /** This is the title for a 400 when a reset link was used, replaced, ran out or never
     * existed. */
    public const DEAD_LINK = "This link doesn't work any more.";

    /** This is the title for a 403 when the Origin or the CSRF token is wrong. */
    public const NOT_FROM_SHOP = "This request didn't come from the shop.";

    /**
     * This method writes the problem. It sends the problem at once. Outside a route nothing else
     * would send it.
     *
     * @param list<array{field: string, code: string, detail: string}> $problems
     * @param ?array<string, string> $debug It's only sent when APP_DEBUG is 1.
     */
    public static function send(
        Engine $app,
        int $status,
        array $problems = [],
        ?array $debug = null,
        ?string $title = null,
    ): void {
        self::write($app, $status, $problems, $debug, $title);
        $app->response()->send();
    }

    /**
     * This method writes the problem into the response. Inside a route Flight sends it afterward.
     *
     * @param list<array{field: string, code: string, detail: string}> $problems
     * @param ?array<string, string> $debug It's only sent when APP_DEBUG is 1.
     */
    public static function write(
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
            ->write(json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}
