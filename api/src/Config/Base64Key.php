<?php

declare(strict_types=1);

namespace TraceXact\Config;

use SensitiveParameter;

/**
 * This class reads a signing key from its Base64 text. An error names the setting and never shows
 * the value.
 */
final class Base64Key
{
    public const MIN_BYTES = 32;

    public static function decode(string $name, #[SensitiveParameter] string $value): string
    {
        $bytes = base64_decode($value, true);

        if ($bytes === false) {
            throw new ConfigError("{$name} isn't valid Base64.");
        }

        if (strlen($bytes) < self::MIN_BYTES) {
            throw new ConfigError($name . ' must be at least ' . self::MIN_BYTES . ' bytes in Base64.');
        }

        return $bytes;
    }
}
