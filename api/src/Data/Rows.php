<?php

declare(strict_types=1);

namespace TraceXact\Data;

use UnexpectedValueException;

/**
 * This class reads typed values out of a row PDO returned. A value of the wrong kind stops the
 * request.
 */
final class Rows
{
    /**
     * @param array<mixed> $row
     */
    public static function text(array $row, string $column): string
    {
        $value = $row[$column] ?? null;

        if (!is_string($value)) {
            throw new UnexpectedValueException("{$column} came back as something other than text.");
        }

        return $value;
    }

    /**
     * @param array<mixed> $row
     */
    public static function number(array $row, string $column): int
    {
        $value = $row[$column] ?? null;

        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && preg_match('/^[0-9]+$/D', $value) === 1) {
            return (int) $value;
        }

        throw new UnexpectedValueException("{$column} came back as something other than a whole number.");
    }
}
