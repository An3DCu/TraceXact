<?php

declare(strict_types=1);

namespace TraceXact\Data;

use Closure;
use PDOException;

/**
 * This class runs work again when MySQL stops it to end a deadlock. Two requests can each hold a
 * row the other needs. MySQL then rolls one of them back with error 1213.
 */
final class Deadlocks
{
    /** The work runs this many times at most. A deadlock on the last try reaches the caller. */
    public const TRIES = 3;

    /** This is MySQL's error number for a transaction it rolled back to end a deadlock. */
    private const DEADLOCK = 1213;

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    public static function retry(Closure $work): mixed
    {
        for ($try = 1; ; $try++) {
            try {
                return $work();
            } catch (PDOException $e) {
                if ($try >= self::TRIES || ($e->errorInfo[1] ?? null) !== self::DEADLOCK) {
                    throw $e;
                }
            }
        }
    }
}
