<?php

declare(strict_types=1);

namespace TraceXact\Routes;

use Closure;
use flight\Engine;
use PDO;
use PDOException;

/**
 * GET /api/health says whether the API can reach its database. It says nothing about why.
 */
final class HealthRoutes
{
    /**
     * @param Closure(): PDO $connect
     */
    public static function register(Engine $app, Closure $connect): void
    {
        $app->route('GET /api/health', static function () use ($app, $connect): void {
            try {
                $connect()->query('SELECT 1');
                $up = true;
            } catch (PDOException) {
                $up = false;
            }

            $response = $app->response();
            $response->status($up ? 200 : 503);
            $response
                ->header('Content-Type', 'application/json')
                ->write(json_encode(['status' => $up ? 'UP' : 'DOWN'], JSON_THROW_ON_ERROR));
        });
    }
}
