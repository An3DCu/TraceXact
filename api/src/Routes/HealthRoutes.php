<?php

declare(strict_types=1);

namespace TraceXact\Routes;

use flight\Engine;
use OpenApi\Attributes as OA;
use PDOException;
use TraceXact\Data\Connection;
use TraceXact\Http\Refusal;
use TraceXact\Http\Reply;
use TraceXact\Security\Limit;
use TraceXact\Security\RateLimiter;

/**
 * GET /api/health says whether the API can reach its database. It says nothing about why.
 */
final class HealthRoutes
{
    #[OA\Get(
        path: '/api/health',
        operationId: 'health',
        summary: 'This says whether the API can reach its database.',
        tags: ['Health'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'The API reaches its database.',
                content: new OA\JsonContent(ref: '#/components/schemas/Health'),
            ),
            new OA\Response(
                response: 503,
                description: "The API can't reach its database.",
                content: new OA\JsonContent(ref: '#/components/schemas/Health'),
            ),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyTries'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
    public static function register(Engine $app, Connection $db, RateLimiter $limiter): void
    {
        $app->route('GET /api/health', Reply::guarded($app, static function () use ($app, $db, $limiter): void {
            try {
                // The limit lives in the database too. Without the database the answer is DOWN.
                $wait = $limiter->take([[Limit::Health, $app->request()->ip]]);

                if ($wait === 0) {
                    $db->pdo()->query('SELECT 1');
                }

                $up = true;
            } catch (PDOException) {
                $wait = 0;
                $up = false;
            }

            if ($wait > 0) {
                throw Refusal::tooMany($wait);
            }

            Reply::json($app, $up ? 200 : 503, ['status' => $up ? 'UP' : 'DOWN']);
        }));
    }
}
