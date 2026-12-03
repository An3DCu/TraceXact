<?php

declare(strict_types=1);

namespace TraceXact\Tests\Support;

/**
 * This holds what the API answered to one test request.
 */
final readonly class Answer
{
    /**
     * @param array<string, int|string|list<string>> $headers
     */
    public function __construct(
        public int $status,
        public array $headers,
        public string $body,
    ) {}

    public function header(string $name): ?string
    {
        foreach ($this->headers as $key => $value) {
            if (strcasecmp((string) $key, $name) === 0) {
                return is_array($value) ? implode(', ', $value) : (string) $value;
            }
        }

        return null;
    }

    /**
     * @return array<mixed>
     */
    public function json(): array
    {
        $data = json_decode($this->body, true, flags: JSON_THROW_ON_ERROR);

        return is_array($data) ? $data : [];
    }
}
