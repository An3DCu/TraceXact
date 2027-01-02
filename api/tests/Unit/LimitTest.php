<?php

declare(strict_types=1);

namespace TraceXact\Tests\Unit;

use PHPUnit\Framework\TestCase;
use TraceXact\Security\Limit;

final class LimitTest extends TestCase
{
    /**
     * Changing a limit means changing this table too.
     */
    public function testTheLimitsAreExactlyThese(): void
    {
        $table = [];

        foreach (Limit::cases() as $limit) {
            $table[$limit->value] = [$limit->tries(), $limit->seconds()];
        }

        self::assertSame([
            'register-hour' => [3, 3_600],
            'register-day' => [10, 86_400],
            'login-minute' => [5, 60],
            'login-hour' => [20, 3_600],
            'login-email' => [5, 900],
            'refresh-minute' => [10, 60],
            'reset-link-hour' => [10, 3_600],
            'reset-link-email' => [3, 3_600],
            'reset-password-hour' => [10, 3_600],
            'health-minute' => [60, 60],
            'catalog-minute' => [120, 60],
            'portfolio-minute' => [120, 60],
            'team-minute' => [120, 60],
            'about-minute' => [120, 60],
            'admin-write-minute' => [60, 60],
            'checkout-hour' => [20, 3_600],
            'orders-minute' => [60, 60],
            'staff-read-minute' => [120, 60],
            'staff-write-minute' => [60, 60],
            'webhook-minute' => [60, 60],
        ], $table);
    }

    public function testTheLongestWindowIsADay(): void
    {
        self::assertSame(86_400, Limit::longestSeconds());
    }
}
