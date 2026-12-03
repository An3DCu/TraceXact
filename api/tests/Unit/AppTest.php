<?php

declare(strict_types=1);

namespace TraceXact\Tests\Unit;

use flight\Engine;
use PHPUnit\Framework\TestCase;
use TraceXact\App;

final class AppTest extends TestCase
{
    public function testItBuildsAFreshAppEachTime(): void
    {
        $first = App::create();
        $second = App::create();

        self::assertInstanceOf(Engine::class, $first);
        self::assertNotSame($first, $second);
    }

    public function testFlightDoesNotPrintItsOwnErrors(): void
    {
        self::assertFalse(App::create()->get('flight.handle_errors'));
    }
}
