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
            'health-minute' => [60, 60],
        ], $table);
    }

    public function testTheLongestWindowIsADay(): void
    {
        self::assertSame(86_400, Limit::longestSeconds());
    }
}
