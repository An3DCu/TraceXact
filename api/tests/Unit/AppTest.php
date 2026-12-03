<?php

declare(strict_types=1);

namespace TraceXact\Tests\Unit;

use flight\Engine;
use flight\net\Request;
use PHPUnit\Framework\TestCase;
use TraceXact\App;
use TraceXact\Tests\Support\Http;

final class AppTest extends TestCase
{
    public function testItBuildsAFreshAppEachTime(): void
    {
        $first = App::create(Http::settings());
        $second = App::create(Http::settings());

        self::assertInstanceOf(Engine::class, $first->engine);
        self::assertNotSame($first->engine, $second->engine);
    }

    public function testFlightDoesNotPrintItsOwnErrors(): void
    {
        self::assertFalse(App::create(Http::settings())->engine->get('flight.handle_errors'));
    }

    public function testNoHeaderOrFieldCanChangeTheMethod(): void
    {
        Request::$allowMethodOverride = true;

        $app = App::create(Http::settings())->engine;

        self::assertFalse($app->get('flight.allow_method_override'));
        self::assertFalse(Request::$allowMethodOverride);
    }
}
