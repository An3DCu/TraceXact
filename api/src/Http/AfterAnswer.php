<?php

declare(strict_types=1);

namespace TraceXact\Http;

use Closure;
use Throwable;

/**
 * This class holds work that runs once the browser has its answer. Nobody
 * waits for a slow mail server then.
 */
final class AfterAnswer
{
    /** @var list<Closure(): void> */
    private array $work = [];

    /**
     * @param Closure(): void $work
     */
    public function add(Closure $work): void
    {
        $this->work[] = $work;
    }

    /**
     * A failure goes to the log. The rest of the work still runs.
     */
    public function run(): void
    {
        if ($this->work === []) {
            return;
        }

        // PHP-FPM has this function. It ends the answer and keeps the script running.
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }

        foreach ($this->work as $work) {
            try {
                $work();
            } catch (Throwable $e) {
                Errors::log($e);
            }
        }

        $this->work = [];
    }
}
