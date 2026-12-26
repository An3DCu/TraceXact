<?php

declare(strict_types=1);

namespace TraceXact\Services;

use TraceXact\Http\Refusal;

/**
 * This class checks the fields of the admin's content routes. Every wrong field is named at once.
 *
 * Every text is trimmed. A one-line field turns each run of spaces, tabs and line breaks into one
 * space. A long field keeps its line breaks. In it a tab becomes a space. Any other control
 * character is refused. No detail line repeats what was sent.
 */
final class ContentRules
{
    public const ITEM_NAME_MAX = 40;
    public const ITEM_DESCRIPTION_MAX = 400;
    public const PRICE_MIN = 1;
    public const PRICE_MAX = 100_000;
    public const PIECE_TITLE_MAX = 60;
    public const PIECE_DESCRIPTION_MAX = 400;
    public const STAFF_NAME_MAX = 60;
    public const STAFF_JOB_MAX = 40;
    public const STAFF_ABOUT_MAX = 300;
    public const ABOUT_TEXT_MAX = 2000;
    public const POSITION_MIN = 1;
    public const POSITION_MAX = 999;

    public const WRITE_A_TITLE = 'Write a title.';
    public const WRITE_A_JOB = 'Write a job.';
    public const WRITE_A_DESCRIPTION = 'Write a description.';
    public const WRITE_ABOUT_THEM = 'Write about them.';
    public const WRITE_THE_TEXT = 'Write the text.';
    public const WRITE_A_PRICE = 'Write a price.';
    public const WRITE_A_POSITION = 'Write a position.';
    public const PRICE_RANGE = 'Use whole cents from 1 to 100,000.';
    public const POSITION_RANGE = 'Use a whole number from 1 to 999.';
    public const LONG_TEXT_CHARACTERS = 'Use letters, numbers, spaces, line breaks and punctuation.';
    public const POSITION_TAKEN = 'That position is taken.';

    /**
     * @param array<string, mixed> $fields
     * @return array{name: string, description: string, price_cents: int}
     *
     * @throws Refusal The status is 400. The refusal names every wrong field.
     */
    public static function catalogChange(array $fields): array
    {
        $problems = [];
        self::unknown($fields, ['name', 'description', 'price_cents'], $problems);
        $name = self::oneLine($fields, 'name', AccountRules::WRITE_A_NAME, self::ITEM_NAME_MAX, $problems);
        $description = self::long($fields, 'description', self::WRITE_A_DESCRIPTION, self::ITEM_DESCRIPTION_MAX, false, $problems);
        $price = self::whole($fields, 'price_cents', self::WRITE_A_PRICE, self::PRICE_MIN, self::PRICE_MAX, self::PRICE_RANGE, $problems);

        if ($problems !== [] || $name === null || $description === null || $price === null) {
            throw new Refusal(400, problems: $problems);
        }

        return ['name' => $name, 'description' => $description, 'price_cents' => $price];
    }

    /**
     * An empty description is kept as empty text.
     *
     * @param array<string, mixed> $fields
     * @return array{title: string, description: string, position: int}
     *
     * @throws Refusal The status is 400. The refusal names every wrong field.
     */
    public static function portfolioFields(array $fields): array
    {
        $problems = [];
        self::unknown($fields, ['title', 'description', 'position'], $problems);
        $title = self::oneLine($fields, 'title', self::WRITE_A_TITLE, self::PIECE_TITLE_MAX, $problems);
        $description = self::long($fields, 'description', self::WRITE_A_DESCRIPTION, self::PIECE_DESCRIPTION_MAX, true, $problems);
        $position = self::position($fields, $problems);

        if ($problems !== [] || $title === null || $description === null || $position === null) {
            throw new Refusal(400, problems: $problems);
        }

        return ['title' => $title, 'description' => $description, 'position' => $position];
    }

    /**
     * @param array<string, mixed> $fields
     * @return array{name: string, job: string, about: string, position: int}
     *
     * @throws Refusal The status is 400. The refusal names every wrong field.
     */
    public static function staffFields(array $fields): array
    {
        $problems = [];
        self::unknown($fields, ['name', 'job', 'about', 'position'], $problems);
        $name = self::oneLine($fields, 'name', AccountRules::WRITE_A_NAME, self::STAFF_NAME_MAX, $problems);
        $job = self::oneLine($fields, 'job', self::WRITE_A_JOB, self::STAFF_JOB_MAX, $problems);
        $about = self::long($fields, 'about', self::WRITE_ABOUT_THEM, self::STAFF_ABOUT_MAX, false, $problems);
        $position = self::position($fields, $problems);

        if ($problems !== [] || $name === null || $job === null || $about === null || $position === null) {
            throw new Refusal(400, problems: $problems);
        }

        return ['name' => $name, 'job' => $job, 'about' => $about, 'position' => $position];
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @throws Refusal The status is 400. The refusal names every wrong field.
     */
    public static function aboutText(array $fields): string
    {
        $problems = [];
        self::unknown($fields, ['text'], $problems);
        $text = self::long($fields, 'text', self::WRITE_THE_TEXT, self::ABOUT_TEXT_MAX, false, $problems);

        if ($problems !== [] || $text === null) {
            throw new Refusal(400, problems: $problems);
        }

        return $text;
    }

    /**
     * @return list<array{field: string, code: string, detail: string}>
     */
    public static function positionTaken(): array
    {
        return [self::problem('position', 'taken', self::POSITION_TAKEN)];
    }

    /**
     * @param array<string, mixed> $fields
     * @param list<array{field: string, code: string, detail: string}> $problems
     */
    private static function oneLine(array $fields, string $field, string $missing, int $max, array &$problems): ?string
    {
        $value = self::string($fields, $field, $missing, $problems);

        if ($value === null) {
            return null;
        }

        $value = (string) preg_replace('/\s+/u', ' ', $value);
        $value = (string) preg_replace('/^\s+|\s+$/uD', '', $value);

        if ($value === '') {
            $problems[] = self::problem($field, 'missing', $missing);

            return null;
        }

        if (preg_match('/\p{Cc}/u', $value) === 1) {
            $problems[] = self::problem($field, 'invalid', AccountRules::NAME_CHARACTERS);

            return null;
        }

        return self::within($field, $value, $max, $problems);
    }

    /**
     * @param array<string, mixed> $fields
     * @param list<array{field: string, code: string, detail: string}> $problems
     */
    private static function long(
        array $fields,
        string $field,
        string $missing,
        int $max,
        bool $mayBeEmpty,
        array &$problems,
    ): ?string {
        $value = self::string($fields, $field, $missing, $problems);

        if ($value === null) {
            return null;
        }

        // A CRLF, a lone CR, U+2028 and U+2029 are each stored as one \n. A tab becomes a space.
        $value = str_replace(["\r\n", "\r", "\u{2028}", "\u{2029}", "\t"], ["\n", "\n", "\n", "\n", ' '], $value);
        $value = (string) preg_replace('/^\s+|\s+$/uD', '', $value);

        if ($value === '' && !$mayBeEmpty) {
            $problems[] = self::problem($field, 'missing', $missing);

            return null;
        }

        if (preg_match('/[^\P{Cc}\n]/u', $value) === 1) {
            $problems[] = self::problem($field, 'invalid', self::LONG_TEXT_CHARACTERS);

            return null;
        }

        return self::within($field, $value, $max, $problems);
    }

    /**
     * @param array<string, mixed> $fields
     * @param list<array{field: string, code: string, detail: string}> $problems
     */
    private static function string(array $fields, string $field, string $missing, array &$problems): ?string
    {
        $value = $fields[$field] ?? null;

        if ($value === null) {
            $problems[] = self::problem($field, 'missing', $missing);

            return null;
        }

        if (!is_string($value)) {
            $problems[] = self::problem($field, 'invalid', AccountRules::WRITE_AS_TEXT);

            return null;
        }

        return $value;
    }

    /**
     * @param list<array{field: string, code: string, detail: string}> $problems
     */
    private static function within(string $field, string $value, int $max, array &$problems): ?string
    {
        if (mb_strlen($value) > $max) {
            $problems[] = self::problem($field, 'too_long', "Use at most {$max} characters.");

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
    private static function whole(
        array $fields,
        string $field,
        string $missing,
        int $min,
        int $max,
        string $range,
        array &$problems,
    ): ?int {
        $value = $fields[$field] ?? null;

        if ($value === null) {
            $problems[] = self::problem($field, 'missing', $missing);

            return null;
        }

        if (!is_int($value) || $value < $min || $value > $max) {
            $problems[] = self::problem($field, 'invalid', $range);

            return null;
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $fields
     * @param list<array{field: string, code: string, detail: string}> $problems
     */
    private static function position(array $fields, array &$problems): ?int
    {
        return self::whole(
            $fields,
            'position',
            self::WRITE_A_POSITION,
            self::POSITION_MIN,
            self::POSITION_MAX,
            self::POSITION_RANGE,
            $problems,
        );
    }

    /**
     * @param array<string, mixed> $fields
     * @param list<string> $known
     * @param list<array{field: string, code: string, detail: string}> $problems
     */
    private static function unknown(array $fields, array $known, array &$problems): void
    {
        foreach (array_keys($fields) as $field) {
            if (!in_array((string) $field, $known, true)) {
                $problems[] = self::problem((string) $field, 'unknown', AccountRules::NOT_USED_HERE);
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
