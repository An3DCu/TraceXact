<?php

declare(strict_types=1);

namespace TraceXact;

use Closure;
use flight\Engine;
use flight\net\Request;
use flight\net\Route;
use PDO;
use Throwable;
use TraceXact\Config\ConfigError;
use TraceXact\Config\Settings;
use TraceXact\Data\Database;
use TraceXact\Http\Errors;
use TraceXact\Http\Problem;
use TraceXact\Routes\HealthRoutes;
use TraceXact\Security\Gate;

/**
 * This class builds the API and runs one request through it.
 */
final class App
{
    /**
     * @param ?Closure(): PDO $connect Opens the database. Tests pass their own.
     */
    public static function create(Settings $settings, ?Closure $connect = null): Engine
    {
        $app = new Engine();

        // Exceptions reach handle(). It answers with a problem instead of Flight's page.
        $app->set('flight.handle_errors', false);
        // A request's method is the one it was sent with. No header or field can change it.
        // Flight applies the setting only when start() runs. The gate reads the request before
        // that. The switch on Request is set here too.
        $app->set('flight.allow_method_override', false);
        Request::$allowMethodOverride = false;

        $connect ??= static fn(): PDO => Database::connect($settings->database);

        $app->map('notFound', static function () use ($app): void {
            Problem::send($app, 404);
        });
        $app->map('methodNotFound', static function (Route $route) use ($app): void {
            $app->response()->header('Allow', implode(', ', $route->methods));
            Problem::send($app, 405);
        });

        HealthRoutes::register($app, $connect);

        return $app;
    }

    /**
     * The front controller calls only this.
     */
    public static function run(): void
    {
        try {
            $settings = Settings::fromEnvironment();
        } catch (ConfigError $e) {
            // The start script stops a bad secret first. This catches one that changed later.
            error_log($e->getMessage());
            $app = new Engine();
            self::secureHeaders($app);
            Problem::send($app, 500);

            return;
        }

        self::handle(self::create($settings), $settings->debug);
    }

    /**
     * Runs one request. The gate goes first and the route after it.
     */
    public static function handle(Engine $app, bool $debug, string $bodyStream = 'php://input'): void
    {
        self::secureHeaders($app);
        $buffers = ob_get_level();

        try {
            $refusal = Gate::check($app->request(), $bodyStream);

            if ($refusal !== null) {
                Problem::send($app, $refusal);

                return;
            }

            $app->start();
        } catch (Throwable $e) {
            // Flight may have left its own output buffer open. Whatever a route had written goes.
            while (ob_get_level() > $buffers) {
                ob_end_clean();
            }

            Errors::report($app, $e, $debug);
        }
    }

    private static function secureHeaders(Engine $app): void
    {
        $app->response()
            ->header('X-Content-Type-Options', 'nosniff')
            ->header('Cache-Control', 'no-store');
    }
}
