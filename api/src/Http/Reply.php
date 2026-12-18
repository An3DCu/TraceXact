<?php

declare(strict_types=1);

namespace TraceXact\Http;

use Closure;
use flight\Engine;

/**
 * This class writes route answers.
 */
final class Reply
{
    /**
     * @param array<string, mixed> $data
     */
    public static function json(Engine $app, int $status, array $data): void
    {
        $response = $app->response();
        $response->status($status);
        $response
            ->header('Content-Type', 'application/json')
            ->write(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /**
     * This method wraps a route. A Refusal it throws becomes a problem answer. A path's params pass
     * through.
     *
     * @param Closure(string...): void $route
     * @return Closure(string...): void
     */
    public static function guarded(Engine $app, Closure $route): Closure
    {
        return static function (string ...$params) use ($app, $route): void {
            try {
                $route(...$params);
            } catch (Refusal $refusal) {
                foreach ($refusal->headers as $name => $value) {
                    $app->response()->header([$name => $value]);
                }

                Problem::write($app, $refusal->status, $refusal->problems, null, $refusal->title);
            }
        };
    }
}
