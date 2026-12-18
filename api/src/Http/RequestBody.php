<?php

declare(strict_types=1);

namespace TraceXact\Http;

use RuntimeException;

/**
 * This class reads a request body without ever holding more than the limit and one byte.
 */
final class RequestBody
{
    /**
     * @return ?string It's the body. Null means it's longer than the limit.
     */
    public static function read(string $stream, int $limit): ?string
    {
        $handle = fopen($stream, 'rb');

        if ($handle === false) {
            throw new RuntimeException('The request body could not be opened.');
        }

        try {
            $body = '';

            while (!feof($handle) && strlen($body) <= $limit) {
                $chunk = fread($handle, max(1, $limit + 1 - strlen($body)));

                if ($chunk === false || $chunk === '') {
                    break;
                }

                $body .= $chunk;
            }
        } finally {
            fclose($handle);
        }

        return strlen($body) > $limit ? null : $body;
    }
}
