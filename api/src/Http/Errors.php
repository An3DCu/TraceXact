<?php

declare(strict_types=1);

namespace TraceXact\Http;

use flight\Engine;
use Throwable;

/**
 * This class turns an exception into a 500 problem. The details go to the container's log. It
 * also logs an exception whose answer is already out.
 */
final class Errors
{
    public static function report(Engine $app, Throwable $e, bool $debug): void
    {
        self::log($e);

        $details = $debug ? [
            'exception' => $e::class,
            'message' => $e->getMessage(),
            'at' => self::place($e->getFile()) . ':' . $e->getLine(),
        ] : null;

        Problem::send($app, 500, [], $details);
    }

    public static function log(Throwable $e): void
    {
        error_log(sprintf(
            '%s: %s at %s:%d%s%s',
            $e::class,
            $e->getMessage(),
            self::place($e->getFile()),
            $e->getLine(),
            PHP_EOL,
            $e->getTraceAsString(),
        ));
    }

    /**
     * This method returns a path inside the API folder without the folder itself.
     */
    private static function place(string $file): string
    {
        $root = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR;

        return str_starts_with($file, $root) ? substr($file, strlen($root)) : basename($file);
    }
}
