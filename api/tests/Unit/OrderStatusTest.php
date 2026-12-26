<?php

declare(strict_types=1);

namespace TraceXact\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TraceXact\Services\OrderStatus;

final class OrderStatusTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function everyStep(): iterable
    {
        yield 'pending and paid' => ['pending', 'paid', 'paid'];
        yield 'pending and failed' => ['pending', 'failed', 'failed'];
        yield 'pending and expired' => ['pending', 'expired', 'expired'];
        yield 'paid and paid' => ['paid', 'paid', 'paid'];
        yield 'paid and failed' => ['paid', 'failed', 'paid'];
        yield 'paid and expired' => ['paid', 'expired', 'paid'];
        yield 'failed and paid' => ['failed', 'paid', 'paid'];
        yield 'failed and failed' => ['failed', 'failed', 'failed'];
        yield 'failed and expired' => ['failed', 'expired', 'failed'];
        yield 'expired and paid' => ['expired', 'paid', 'paid'];
        yield 'expired and failed' => ['expired', 'failed', 'expired'];
        yield 'expired and expired' => ['expired', 'expired', 'expired'];
    }

    #[DataProvider('everyStep')]
    public function testAnEventLeadsToOneStatus(string $now, string $event, string $next): void
    {
        self::assertSame($next, OrderStatus::from($now)->after(OrderStatus::from($event))->value);
    }
}
