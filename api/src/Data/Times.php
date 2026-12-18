<?php

declare(strict_types=1);

namespace TraceXact\Data;

use DateTimeImmutable;
use DateTimeZone;
use UnexpectedValueException;

/**
 * This class turns times into DATETIME(3) text and back. Every stored time is UTC.
 */
final class Times
{
    public const FORMAT = 'Y-m-d H:i:s.v';

    public static function toSql(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT);
    }

    public static function fromSql(string $text): DateTimeImmutable
    {
        $time = DateTimeImmutable::createFromFormat('!' . self::FORMAT, $text, new DateTimeZone('UTC'));

        if ($time === false) {
            throw new UnexpectedValueException("{$text} isn't a DATETIME(3).");
        }

        return $time;
    }

    /**
     * This method returns the Unix time in whole milliseconds. Anything finer is dropped.
     */
    public static function toMilliseconds(DateTimeImmutable $time): int
    {
        return (int) $time->format('Uv');
    }

    public static function fromMilliseconds(int $milliseconds): DateTimeImmutable
    {
        $text = sprintf('%d.%03d', intdiv($milliseconds, 1000), $milliseconds % 1000);
        $time = DateTimeImmutable::createFromFormat('U.v', $text, new DateTimeZone('UTC'));

        if ($time === false) {
            throw new UnexpectedValueException("{$milliseconds} isn't a time.");
        }

        return $time;
    }
}
