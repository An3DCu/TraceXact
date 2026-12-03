<?php

declare(strict_types=1);

namespace TraceXact\Security;

/**
 * Each case is one fixed window of a rate limit. This is the one place the numbers live.
 *
 * A window starts at its first try and ends a set number of seconds later.
 */
enum Limit: string
{
    case RegisterHour = 'register-hour';
    case RegisterDay = 'register-day';
    case LogInMinute = 'login-minute';
    case LogInHour = 'login-hour';
    case LogInEmail = 'login-email';
    case Refresh = 'refresh-minute';
    case Health = 'health-minute';

    public function tries(): int
    {
        return match ($this) {
            self::RegisterHour => 3,
            self::RegisterDay => 10,
            self::LogInMinute => 5,
            self::LogInHour => 20,
            self::LogInEmail => 5,
            self::Refresh => 10,
            self::Health => 60,
        };
    }

    public function seconds(): int
    {
        return match ($this) {
            self::RegisterHour, self::LogInHour => 3_600,
            self::RegisterDay => 86_400,
            self::LogInMinute, self::Refresh, self::Health => 60,
            self::LogInEmail => 900,
        };
    }

    /**
     * Returns the longest window of any limit. A row is kept a day past it.
     */
    public static function longestSeconds(): int
    {
        return max(array_map(static fn(self $limit): int => $limit->seconds(), self::cases()));
    }
}
