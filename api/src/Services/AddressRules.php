<?php

declare(strict_types=1);

namespace TraceXact\Services;

use TraceXact\Http\Refusal;

/**
 * This class checks the fields of the address form. Every wrong field is named at once. No detail
 * line repeats what was sent.
 */
final class AddressRules
{
    /** Each field has the line for a missing value, its fewest characters and its most. */
    private const FIELDS = [
        'name' => ['Write a name.', 2, 80],
        'street' => ['Write a street.', 2, 100],
        'postal_code' => ['Write a postal code.', 2, 12],
        'city' => ['Write a city.', 2, 60],
        'country' => ['Write a country.', 2, 60],
        'phone' => ['Write a phone number.', 6, 20],
    ];
    public const PHONE_CHARACTERS = 'Use digits, spaces and a + at the start.';

    /**
     * @param array<string, mixed> $fields
     *
     * @throws Refusal The status is 400. The refusal names every wrong field.
     */
    public static function address(array $fields): Address
    {
        $problems = [];
        $values = array_fill_keys(array_keys(self::FIELDS), '');

        foreach (self::FIELDS as $field => [$missing, $fewest, $most]) {
            $values[$field] = self::read($fields[$field] ?? null, $field, $missing, $fewest, $most, $problems);
        }

        foreach (array_keys($fields) as $field) {
            if (!array_key_exists($field, self::FIELDS)) {
                $problems[] = self::problem((string) $field, 'unknown', AccountRules::NOT_USED_HERE);
            }
        }

        if ($problems !== []) {
            throw new Refusal(400, problems: $problems);
        }

        return new Address(
            $values['name'],
            $values['street'],
            $values['postal_code'],
            $values['city'],
            $values['country'],
            $values['phone'],
        );
    }

    /**
     * This method reads one field. It's trimmed to one line. A run of spaces becomes one.
     *
     * @param list<array{field: string, code: string, detail: string}> $problems
     */
    private static function read(
        mixed $value,
        string $field,
        string $missing,
        int $fewest,
        int $most,
        array &$problems,
    ): string {
        if ($value !== null && !is_string($value)) {
            $problems[] = self::problem($field, 'invalid', AccountRules::WRITE_AS_TEXT);

            return '';
        }

        $value = trim((string) preg_replace('/\s+/u', ' ', $value ?? ''));
        $length = mb_strlen($value);

        if ($value === '') {
            $problems[] = self::problem($field, 'missing', $missing);
        } elseif ($field === 'phone' && preg_match('/^\+?[0-9 ]+$/D', $value) !== 1) {
            $problems[] = self::problem($field, 'invalid', self::PHONE_CHARACTERS);
        } elseif (preg_match('/\p{Cc}/u', $value) === 1) {
            $problems[] = self::problem($field, 'invalid', AccountRules::NAME_CHARACTERS);
        } elseif ($length < $fewest) {
            $problems[] = self::problem($field, 'too_short', "Use at least {$fewest} characters.");
        } elseif ($length > $most) {
            $problems[] = self::problem($field, 'too_long', "Use at most {$most} characters.");
        }

        return $value;
    }

    /**
     * @return array{field: string, code: string, detail: string}
     */
    private static function problem(string $field, string $code, string $detail): array
    {
        return ['field' => $field, 'code' => $code, 'detail' => $detail];
    }
}
