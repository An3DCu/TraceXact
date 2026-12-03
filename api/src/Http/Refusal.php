<?php

declare(strict_types=1);

namespace TraceXact\Http;

use RuntimeException;

/**
 * A route throws this to answer with a problem. The route's wrapper sends it.
 */
final class Refusal extends RuntimeException
{
    /**
     * @param list<array{field: string, code: string, detail: string}> $problems
     * @param array<string, string|list<string>> $headers A list sends one header line per item.
     */
    public function __construct(
        public readonly int $status,
        public readonly ?string $title = null,
        public readonly array $problems = [],
        public readonly array $headers = [],
    ) {
        parent::__construct($title ?? "Refused with {$status}.");
    }

    public static function tooMany(int $seconds): self
    {
        return new self(429, headers: ['Retry-After' => (string) $seconds]);
    }
}
