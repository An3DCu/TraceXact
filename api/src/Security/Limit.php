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
    case ResetLink = 'reset-link-hour';
    case ResetLinkEmail = 'reset-link-email';
    case ResetPassword = 'reset-password-hour';
    case Health = 'health-minute';
    case Catalog = 'catalog-minute';
    case Portfolio = 'portfolio-minute';
    case Team = 'team-minute';
    case About = 'about-minute';
    // The writes of the admin's routes share this one. It counts per account.
    case AdminWrite = 'admin-write-minute';
    // These four count per account too. A customer's order routes share the second. The reads of the
    // staff's routes and the admin's list of the staff share the third. The writes of the staff's
    // routes share the fourth.
    case Checkout = 'checkout-hour';
    case Orders = 'orders-minute';
    case StaffRead = 'staff-read-minute';
    case StaffWrite = 'staff-write-minute';
    case Webhook = 'webhook-minute';

    public function tries(): int
    {
        return match ($this) {
            self::RegisterHour => 3,
            self::RegisterDay => 10,
            self::LogInMinute => 5,
            self::LogInHour => 20,
            self::LogInEmail => 5,
            self::Refresh, self::ResetLink, self::ResetPassword => 10,
            self::ResetLinkEmail => 3,
            self::Health => 60,
            self::Catalog, self::Portfolio, self::Team, self::About, self::StaffRead => 120,
            self::AdminWrite, self::Webhook, self::Orders, self::StaffWrite => 60,
            self::Checkout => 20,
        };
    }

    public function seconds(): int
    {
        return match ($this) {
            self::RegisterHour, self::LogInHour, self::Checkout,
            self::ResetLink, self::ResetLinkEmail, self::ResetPassword => 3_600,
            self::RegisterDay => 86_400,
            self::LogInMinute, self::Refresh, self::Health,
            self::Catalog, self::Portfolio, self::Team, self::About,
            self::AdminWrite, self::Webhook, self::Orders, self::StaffRead, self::StaffWrite => 60,
            self::LogInEmail => 900,
        };
    }

    /**
     * This method returns the longest window of any limit. A row is kept a day past it.
     */
    public static function longestSeconds(): int
    {
        return max(array_map(static fn(self $limit): int => $limit->seconds(), self::cases()));
    }
}
