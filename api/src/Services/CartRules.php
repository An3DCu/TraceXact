<?php

declare(strict_types=1);

namespace TraceXact\Services;

use InvalidArgumentException;
use Normalizer;
use TraceXact\Http\Refusal;
use TraceXact\Ids\UuidV7;

/**
 * This class checks the fields of the cart routes. Every wrong field is named at once.
 *
 * The app checks a text by the same rule in web/src/api/engraving.ts. The tests of both read the
 * cases in tests/Support/engraving-cases.json. No detail line repeats what was sent.
 */
final class CartRules
{
    public const TEXT_MAX = 30;
    public const QUANTITY_MAX = 10;
    public const LINES_MAX = 20;

    public const WRITE_YOUR_TEXT = 'Write your text.';
    public const TEXT_CHARACTERS = "Use letters, numbers, spaces and . , ' - & ! ?";
    public const QUANTITY_RANGE = 'Use a whole number from 1 to 10.';
    public const PICK_AN_ITEM = 'Pick an item from the catalog.';
    public const LINES_AS_LIST = 'Send the lines as a list.';
    public const UUID_AS_KEY = 'Send a UUID as the key.';
    public const CART_FULL = 'Your cart is full.';
    public const NO_ROOM = "Those lines don't fit in your cart.";

    /**
     * @param array<string, mixed> $fields
     *
     * @throws Refusal The status is 400. The refusal names every wrong field.
     */
    public static function line(array $fields): CartLine
    {
        $problems = [];
        $line = self::readLine($fields, '', $problems);

        if ($line === null) {
            throw new Refusal(400, problems: $problems);
        }

        return $line;
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @throws Refusal The status is 400. The refusal names every wrong field.
     */
    public static function quantity(array $fields): int
    {
        $problems = [];
        $quantity = self::readQuantity($fields, '', $problems);
        self::unknown($fields, ['quantity'], '', $problems);

        if ($problems !== [] || $quantity === null) {
            throw new Refusal(400, problems: $problems);
        }

        return $quantity;
    }

    /**
     * This method reads a guest's move. A line's field in a problem starts with the line's place in
     * the list.
     *
     * @param array<string, mixed> $fields
     *
     * @throws Refusal The status is 400. The refusal names every wrong field.
     */
    public static function guestMove(array $fields): GuestMove
    {
        $problems = [];
        $key = self::readId($fields, 'key', '', self::UUID_AS_KEY, $problems);
        self::unknown($fields, ['key', 'lines'], '', $problems);
        $sent = $fields['lines'] ?? null;

        if (!is_array($sent) || !array_is_list($sent)) {
            $problems[] = self::problem('lines', $sent === null ? 'missing' : 'invalid', self::LINES_AS_LIST);

            throw new Refusal(400, problems: $problems);
        }

        if (count($sent) > self::LINES_MAX) {
            throw self::noRoom();
        }

        $lines = [];

        foreach ($sent as $place => $line) {
            if (!is_array($line) || ($line !== [] && array_is_list($line))) {
                $problems[] = self::problem("lines.{$place}", 'invalid', self::LINES_AS_LIST);

                continue;
            }

            /** @var array<string, mixed> $line */
            $read = self::readLine($line, "lines.{$place}.", $problems);

            if ($read !== null) {
                $lines[] = $read;
            }
        }

        if ($problems !== [] || $key === null) {
            throw new Refusal(400, problems: $problems);
        }

        return new GuestMove($key, $lines);
    }

    public static function full(): Refusal
    {
        return new Refusal(400, self::CART_FULL);
    }

    public static function noRoom(): Refusal
    {
        return new Refusal(400, self::NO_ROOM);
    }

    public static function unknownItem(string $field): Refusal
    {
        return new Refusal(400, problems: [self::problem($field, 'invalid', self::PICK_AN_ITEM)]);
    }

    /**
     * @param array<string, mixed> $fields
     * @param list<array{field: string, code: string, detail: string}> $problems
     */
    private static function readLine(array $fields, string $prefix, array &$problems): ?CartLine
    {
        $before = count($problems);
        $itemId = self::readId($fields, 'item_id', $prefix, self::PICK_AN_ITEM, $problems);
        $text = self::readText($fields, $prefix, $problems);
        $quantity = self::readQuantity($fields, $prefix, $problems);
        self::unknown($fields, ['item_id', 'text', 'quantity'], $prefix, $problems);

        if (count($problems) > $before || $itemId === null || $text === null || $quantity === null) {
            return null;
        }

        return new CartLine($itemId, $text, $quantity);
    }

    /**
     * @param array<string, mixed> $fields
     * @param list<array{field: string, code: string, detail: string}> $problems
     */
    private static function readId(
        array $fields,
        string $name,
        string $prefix,
        string $wrong,
        array &$problems,
    ): ?string {
        $value = $fields[$name] ?? null;

        if (is_string($value)) {
            try {
                return UuidV7::fromText($value);
            } catch (InvalidArgumentException) {
                // A malformed id gets the same line as an unknown one.
            }
        }

        $problems[] = self::problem($prefix . $name, $value === null ? 'missing' : 'invalid', $wrong);

        return null;
    }

    /**
     * This method reads the line the laser draws. Curly apostrophes become straight. Spaces at
     * either end go. A run of spaces becomes one. A letter sent in two parts becomes one letter.
     *
     * @param array<string, mixed> $fields
     * @param list<array{field: string, code: string, detail: string}> $problems
     */
    private static function readText(array $fields, string $prefix, array &$problems): ?string
    {
        $value = $fields['text'] ?? null;

        if ($value !== null && !is_string($value)) {
            $problems[] = self::problem($prefix . 'text', 'invalid', AccountRules::WRITE_AS_TEXT);

            return null;
        }

        $value = str_replace(["\u{2018}", "\u{2019}"], "'", $value ?? '');
        $value = trim((string) preg_replace('/\s+/u', ' ', $value));

        $value = (string) Normalizer::normalize($value, Normalizer::FORM_C);

        if ($value === '') {
            $problems[] = self::problem($prefix . 'text', 'missing', self::WRITE_YOUR_TEXT);

            return null;
        }

        if (preg_match("/^(?:(?=\\p{L})\\p{Latin}|[0-9 .,'\\-&!?])+$/uD", $value) !== 1) {
            $problems[] = self::problem($prefix . 'text', 'invalid', self::TEXT_CHARACTERS);

            return null;
        }

        if (mb_strlen($value) > self::TEXT_MAX) {
            $problems[] = self::problem($prefix . 'text', 'too_long', 'Use at most ' . self::TEXT_MAX . ' characters.');

            return null;
        }

        return $value;
    }

    /**
     * Only a JSON whole number counts. A string or a number with a fraction doesn't.
     *
     * @param array<string, mixed> $fields
     * @param list<array{field: string, code: string, detail: string}> $problems
     */
    private static function readQuantity(array $fields, string $prefix, array &$problems): ?int
    {
        $value = $fields['quantity'] ?? null;

        if (!is_int($value) || $value < 1 || $value > self::QUANTITY_MAX) {
            $problems[] = self::problem(
                $prefix . 'quantity',
                $value === null ? 'missing' : 'invalid',
                self::QUANTITY_RANGE,
            );

            return null;
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $fields
     * @param list<string> $known
     * @param list<array{field: string, code: string, detail: string}> $problems
     */
    private static function unknown(array $fields, array $known, string $prefix, array &$problems): void
    {
        foreach (array_keys($fields) as $field) {
            if (!in_array((string) $field, $known, true)) {
                $problems[] = self::problem($prefix . $field, 'unknown', AccountRules::NOT_USED_HERE);
            }
        }
    }

    /**
     * @return array{field: string, code: string, detail: string}
     */
    private static function problem(string $field, string $code, string $detail): array
    {
        return ['field' => $field, 'code' => $code, 'detail' => $detail];
    }
}
