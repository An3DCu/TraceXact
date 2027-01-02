<?php

declare(strict_types=1);

namespace TraceXact\Tests\Support;

use Closure;

/**
 * This class gives a piece of work an error log of its own. The test's output stays clean.
 */
final class ErrorLog
{
    /**
     * @param Closure(): mixed $work
     * @return string It's what the work logged.
     */
    public static function during(Closure $work): string
    {
        $log = (string) tempnam(sys_get_temp_dir(), 'log');
        $previous = (string) ini_get('error_log');
        ini_set('error_log', $log);

        try {
            $work();

            return (string) file_get_contents($log);
        } finally {
            ini_set('error_log', $previous);
            unlink($log);
        }
    }
}
