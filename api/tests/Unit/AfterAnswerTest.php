<?php

declare(strict_types=1);

namespace TraceXact\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use TraceXact\Http\AfterAnswer;
use TraceXact\Tests\Support\ErrorLog;

final class AfterAnswerTest extends TestCase
{
    public function testTheWorkRunsOnceAndInOrder(): void
    {
        $done = [];
        $after = new AfterAnswer();
        $after->add(function () use (&$done): void {
            $done[] = 'first';
        });
        $after->add(function () use (&$done): void {
            $done[] = 'second';
        });
        self::assertSame([], $done);

        $after->run();
        $after->run();

        self::assertSame(['first', 'second'], $done);
    }

    public function testAFailureGoesToTheLogAndTheRestStillRuns(): void
    {
        $done = false;
        $after = new AfterAnswer();
        $after->add(static fn() => throw new RuntimeException('The table is gone.'));
        $after->add(function () use (&$done): void {
            $done = true;
        });

        $logged = ErrorLog::during(static fn() => $after->run());

        self::assertTrue($done);
        self::assertStringContainsString('The table is gone.', $logged);
    }
}
