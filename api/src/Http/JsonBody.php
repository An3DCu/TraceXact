<?php

declare(strict_types=1);

namespace TraceXact\Http;

use flight\net\Request;
use JsonException;

/**
 * This class reads a request body as a JSON object.
 */
final class JsonBody
{
    private const DEPTH = 16;

    /**
     * @return array<string, mixed>
     *
     * @throws Refusal The status is 415 for another content type. It's 400 for a body that isn't
     * a JSON object.
     */
    public static function fields(Request $request): array
    {
        $type = strtolower(trim(explode(';', $request->type)[0]));

        if ($type !== 'application/json') {
            throw new Refusal(415);
        }

        try {
            $data = json_decode($request->getBody(), true, self::DEPTH, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new Refusal(400, Problem::NOT_JSON);
        }

        if (!is_array($data) || ($data !== [] && array_is_list($data))) {
            throw new Refusal(400, Problem::NOT_AN_OBJECT);
        }

        /** @var array<string, mixed> $data */
        return $data;
    }
}
