<?php

declare(strict_types=1);

namespace TraceXact\Ids;

use InvalidArgumentException;

/**
 * This makes UUID version 7 ids as RFC 9562 lays them out.
 *
 * The first 48 bits are the Unix time in milliseconds. New ids sort after older ones.
 * The rest is random apart from the version and variant bits.
 */
final class UuidV7
{
    /**
     * This method makes a new id as 16 bytes. BINARY(16) stores that form.
     */
    public static function generate(?int $unixMilliseconds = null): string
    {
        $ms = $unixMilliseconds ?? (int) floor(microtime(true) * 1000);

        if ($ms < 0 || $ms >= 2 ** 48) {
            throw new InvalidArgumentException('The time must fit in 48 bits.');
        }

        $time = substr(pack('J', $ms), 2);
        $random = random_bytes(10);

        // Byte 6 holds the version in its high 4 bits.
        // Byte 8 holds the variant 10 in its high 2 bits.
        $random[0] = chr((ord($random[0]) & 0x0F) | 0x70);
        $random[2] = chr((ord($random[2]) & 0x3F) | 0x80);

        return $time . $random;
    }

    /**
     * This method returns the 36-character text form. An example is
     * 017f22e2-79b0-7cc3-98c4-dc0c0c07398f.
     */
    public static function toText(string $bytes): string
    {
        if (strlen($bytes) !== 16) {
            throw new InvalidArgumentException('A UUID is 16 bytes.');
        }

        $hex = bin2hex($bytes);

        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4)
            . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
    }

    /**
     * This method turns the 36-character text form back into 16 bytes. Capital letters are
     * refused.
     */
    public static function fromText(string $text): string
    {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $text) !== 1) {
            throw new InvalidArgumentException("This isn't a UUID in text form.");
        }

        return (string) hex2bin(str_replace('-', '', $text));
    }
}
