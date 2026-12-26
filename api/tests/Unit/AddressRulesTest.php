<?php

declare(strict_types=1);

namespace TraceXact\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TraceXact\Http\Refusal;
use TraceXact\Services\AddressRules;

final class AddressRulesTest extends TestCase
{
    public const ADDRESS = [
        'name' => 'Casey Demo',
        'street' => '1 Test Street',
        'postal_code' => '00000',
        'city' => 'Testville',
        'country' => 'Testland',
        'phone' => '+1 555 0100',
    ];

    public function testAnAddressIsCleanedUp(): void
    {
        $address = AddressRules::address([
            'name' => "  Casey \n  Demo ",
            'street' => "Đorđa Šćepanovića\t5",
            'phone' => ' +1  555 0100 ',
        ] + self::ADDRESS);

        self::assertSame(
            ['Casey Demo', 'Đorđa Šćepanovića 5', '00000', 'Testville', 'Testland', '+1 555 0100'],
            array_values(get_object_vars($address)),
        );
    }

    /**
     * @return iterable<string, array{string, int, int}>
     */
    public static function lengths(): iterable
    {
        yield 'name' => ['name', 2, 80];
        yield 'street' => ['street', 2, 100];
        yield 'postal code' => ['postal_code', 2, 12];
        yield 'city' => ['city', 2, 60];
        yield 'country' => ['country', 2, 60];
        yield 'phone' => ['phone', 6, 20];
    }

    #[DataProvider('lengths')]
    public function testAFieldPassesAtItsLimitsAndFailsPastThem(string $field, int $fewest, int $most): void
    {
        $letter = $field === 'phone' ? '1' : 'š';

        AddressRules::address([$field => str_repeat($letter, $fewest)] + self::ADDRESS);
        AddressRules::address([$field => str_repeat($letter, $most)] + self::ADDRESS);

        self::assertSame(
            [['field' => $field, 'code' => 'too_short', 'detail' => "Use at least {$fewest} characters."]],
            self::problems([$field => str_repeat($letter, $fewest - 1)] + self::ADDRESS),
        );
        self::assertSame(
            [['field' => $field, 'code' => 'too_long', 'detail' => "Use at most {$most} characters."]],
            self::problems([$field => str_repeat($letter, $most + 1)] + self::ADDRESS),
        );
    }

    public function testEveryMissingFieldIsNamedAtOnce(): void
    {
        self::assertSame([
            ['field' => 'name', 'code' => 'missing', 'detail' => 'Write a name.'],
            ['field' => 'street', 'code' => 'missing', 'detail' => 'Write a street.'],
            ['field' => 'postal_code', 'code' => 'missing', 'detail' => 'Write a postal code.'],
            ['field' => 'city', 'code' => 'missing', 'detail' => 'Write a city.'],
            ['field' => 'country', 'code' => 'missing', 'detail' => 'Write a country.'],
            ['field' => 'phone', 'code' => 'missing', 'detail' => 'Write a phone number.'],
            ['field' => 'total_cents', 'code' => 'unknown', 'detail' => "This field isn't used here."],
        ], self::problems(['name' => ' ', 'total_cents' => 1]));
    }

    /**
     * @return iterable<string, array{string, mixed, string}>
     */
    public static function wrong(): iterable
    {
        yield 'a number as a name' => ['name', 5, 'Write this as text.'];
        yield 'a control character' => ['city', "Test\u{7}ville", 'Use letters, numbers, spaces and punctuation.'];
        yield 'letters in a phone' => ['phone', '555 CALL', 'Use digits, spaces and a + at the start.'];
        yield 'a + in the middle' => ['phone', '1 +555 0100', 'Use digits, spaces and a + at the start.'];
        yield 'a hyphen in a phone' => ['phone', '555-0100', 'Use digits, spaces and a + at the start.'];
    }

    #[DataProvider('wrong')]
    public function testAWrongValueGetsItsLine(string $field, mixed $value, string $detail): void
    {
        self::assertSame(
            [['field' => $field, 'code' => 'invalid', 'detail' => $detail]],
            self::problems([$field => $value] + self::ADDRESS),
        );
    }

    /**
     * @param array<string, mixed> $fields
     * @return list<array{field: string, code: string, detail: string}>
     */
    private static function problems(array $fields): array
    {
        try {
            AddressRules::address($fields);
        } catch (Refusal $refusal) {
            self::assertSame(400, $refusal->status);

            return $refusal->problems;
        }

        self::fail('The address passed.');
    }
}
