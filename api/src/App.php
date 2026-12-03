<?php

declare(strict_types=1);

namespace TraceXact;

use flight\Engine;

/**
 * This class builds the API.
 */
final class App
{
    public static function create(): Engine
    {
        $app = new Engine();
        $app->set('flight.handle_errors', false);

        return $app;
    }
}
