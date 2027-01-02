<?php

declare(strict_types=1);

namespace TraceXact\Routes;

use InvalidArgumentException;
use TraceXact\Http\Refusal;
use TraceXact\Ids\UuidV7;

/**
 * This class turns a path's id into 16 bytes. A malformed id gets the same 404 as an unknown one.
 */
final class PathId
{
    /**
     * @throws Refusal The status is 404.
     */
    public static function bytes(string $id): string
    {
        try {
            return UuidV7::fromText($id);
        } catch (InvalidArgumentException) {
            throw new Refusal(404);
        }
    }
}
