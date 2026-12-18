<?php

declare(strict_types=1);

namespace TraceXact\Config;

/**
 * This class reads settings from the environment. Compose passes them in from .env.
 */
final class Environment
{
    public static function required(string $name): string
    {
        $value = getenv($name);

        if ($value === false || $value === '') {
            throw new ConfigError("{$name} is empty. Copy .env.example to .env and fill it in.");
        }

        return $value;
    }

    public static function optional(string $name, string $default): string
    {
        $value = getenv($name);

        return $value === false || $value === '' ? $default : $value;
    }
}
