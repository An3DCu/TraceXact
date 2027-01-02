<?php

declare(strict_types=1);

namespace TraceXact\Tests\Unit;

use PHPUnit\Framework\TestCase;
use TraceXact\Services\EndedBy;
use TraceXact\Services\OrderStep;
use TraceXact\Services\TimelineStep;

final class OrderStepTest extends TestCase
{
    public function testTheStepsComeInOneOrder(): void
    {
        self::assertSame(OrderStep::Making, OrderStep::after(null));
        self::assertSame(OrderStep::Sent, OrderStep::after(OrderStep::Making));
        self::assertSame(OrderStep::Delivered, OrderStep::after(OrderStep::Sent));
        self::assertNull(OrderStep::after(OrderStep::Delivered));

        foreach (OrderStep::cases() as $step) {
            self::assertSame($step, OrderStep::after($step->before()));
        }
    }

    public function testEachReasonHasALineInTheTimeline(): void
    {
        self::assertSame(
            [TimelineStep::TimedOut, TimelineStep::Replaced, TimelineStep::NoPage],
            array_map(static fn(EndedBy $reason): TimelineStep => $reason->line(), EndedBy::cases()),
        );
    }
}
