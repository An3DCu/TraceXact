<?php

declare(strict_types=1);

namespace TraceXact\Tests\Unit;

use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TraceXact\Http\Refusal;
use TraceXact\Ids\UuidV7;
use TraceXact\Services\CartLine;
use TraceXact\Services\CartRules;

final class CartRulesTest extends TestCase
{
    private const ITEM = '01a27b6f-ed01-7e3b-b15b-842ca7b32ff6';
    private const MOVE = '0c6b8f2e-3d14-4a57-9e08-5b7f1a2c9d63';

    /**
     * @return iterable<string, array{string, ?string, ?string}>
     */
    public static function engravings(): iterable
    {
        $file = (string) file_get_contents(dirname(__DIR__) . '/Support/engraving-cases.json');

        /** @var list<array{name: string, sent: string, stored: ?string, problem: ?string}> $cases */
        $cases = json_decode($file, true, 8, JSON_THROW_ON_ERROR);

        foreach ($cases as $case) {
            yield $case['name'] => [$case['sent'], $case['stored'], $case['problem']];
        }
    }

    #[DataProvider('engravings')]
    public function testATextIsStoredCleanOrGetsItsLine(string $sent, ?string $stored, ?string $problem): void
    {
        $fields = ['item_id' => self::ITEM, 'text' => $sent, 'quantity' => 1];

        if ($stored !== null) {
            self::assertSame($stored, CartRules::line($fields)->text);

            return;
        }

        $problems = self::problems(static fn(array $f): mixed => CartRules::line($f), $fields);
        self::assertSame([['text', $problem]], self::fieldsAndLines($problems));
    }

    /**
     * @return iterable<string, array{mixed, bool}>
     */
    public static function quantities(): iterable
    {
        yield '1' => [1, true];
        yield '10' => [10, true];
        yield '0' => [0, false];
        yield '11' => [11, false];
        yield 'minus one' => [-1, false];
        yield 'a fraction' => [1.5, false];
        yield 'a whole number as a float' => [2.0, false];
        yield 'text' => ['2', false];
        yield 'true' => [true, false];
        yield 'null' => [null, false];
    }

    #[DataProvider('quantities')]
    public function testAQuantityIsAWholeNumberFrom1To10(mixed $quantity, bool $passes): void
    {
        $line = ['item_id' => self::ITEM, 'text' => 'Happy 30', 'quantity' => $quantity];

        if ($passes) {
            self::assertSame($quantity, CartRules::quantity(['quantity' => $quantity]));
            self::assertSame($quantity, CartRules::line($line)->quantity);

            return;
        }

        $wrong = [['quantity', 'Use a whole number from 1 to 10.']];
        self::assertSame(
            $wrong,
            self::fieldsAndLines(self::problems(static fn(array $f): mixed => CartRules::line($f), $line)),
        );
        self::assertSame(
            $wrong,
            self::fieldsAndLines(
                self::problems(static fn(array $f): mixed => CartRules::quantity($f), ['quantity' => $quantity]),
            ),
        );
    }

    public function testEveryWrongFieldOfALineIsNamedAtOnce(): void
    {
        self::assertSame([
            ['field' => 'item_id', 'code' => 'missing', 'detail' => 'Pick an item from the catalog.'],
            ['field' => 'text', 'code' => 'missing', 'detail' => 'Write your text.'],
            ['field' => 'quantity', 'code' => 'missing', 'detail' => 'Use a whole number from 1 to 10.'],
        ], self::problems(static fn(array $f): mixed => CartRules::line($f), []));

        self::assertSame([
            ['field' => 'item_id', 'code' => 'invalid', 'detail' => 'Pick an item from the catalog.'],
            ['field' => 'text', 'code' => 'invalid', 'detail' => 'Write this as text.'],
            ['field' => 'quantity', 'code' => 'invalid', 'detail' => 'Use a whole number from 1 to 10.'],
            ['field' => 'price_cents', 'code' => 'unknown', 'detail' => "This field isn't used here."],
        ], self::problems(
            static fn(array $f): mixed => CartRules::line($f),
            ['item_id' => 'coaster', 'text' => 5, 'quantity' => 11, 'price_cents' => 1],
        ));
    }

    public function testAGuestsLinesAreReadInTheirOrder(): void
    {
        $move = CartRules::guestMove(['key' => self::MOVE, 'lines' => [
            ['item_id' => self::ITEM, 'text' => 'One', 'quantity' => 1],
            ['item_id' => self::ITEM, 'text' => ' Two ', 'quantity' => 2],
        ]]);

        self::assertEquals([
            new CartLine(UuidV7::fromText(self::ITEM), 'One', 1),
            new CartLine(UuidV7::fromText(self::ITEM), 'Two', 2),
        ], $move->lines);
        self::assertSame(UuidV7::fromText(self::MOVE), $move->key);
        self::assertSame([], CartRules::guestMove(['key' => self::MOVE, 'lines' => []])->lines);
    }

    public function testAGuestsWrongLineIsNamedByItsPlace(): void
    {
        $fields = ['key' => self::MOVE, 'lines' => [
            ['item_id' => self::ITEM, 'text' => 'One', 'quantity' => 1, 'price_cents' => 1],
            ['item_id' => self::ITEM, 'text' => '♥', 'quantity' => 1],
            'three',
        ]];

        self::assertSame([
            ['lines.0.price_cents', "This field isn't used here."],
            ['lines.1.text', "Use letters, numbers, spaces and . , ' - & ! ?"],
            ['lines.2', 'Send the lines as a list.'],
        ], self::fieldsAndLines(self::problems(static fn(array $f): mixed => CartRules::guestMove($f), $fields)));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function notLists(): iterable
    {
        yield 'missing' => [[], 'missing'];
        yield 'text' => [['lines' => 'one'], 'invalid'];
        yield 'an object' => [['lines' => ['a' => 1]], 'invalid'];
    }

    /**
     * @param array<string, mixed> $fields
     */
    #[DataProvider('notLists')]
    public function testAGuestsLinesMustBeAList(array $fields, string $code): void
    {
        self::assertSame(
            [['field' => 'lines', 'code' => $code, 'detail' => 'Send the lines as a list.']],
            self::problems(static fn(array $f): mixed => CartRules::guestMove($f), $fields + ['key' => self::MOVE]),
        );
    }

    public function testAMoveNeedsAKey(): void
    {
        foreach (['missing' => [], 'invalid' => ['key' => 'one']] as $code => $fields) {
            self::assertSame(
                [['field' => 'key', 'code' => $code, 'detail' => 'Send a UUID as the key.']],
                self::problems(static fn(array $f): mixed => CartRules::guestMove($f), $fields + ['lines' => []]),
            );
        }
    }

    public function testMoreThan20GuestLinesDontFit(): void
    {
        $line = ['item_id' => self::ITEM, 'text' => 'One', 'quantity' => 1];
        self::assertCount(20, CartRules::guestMove(['key' => self::MOVE, 'lines' => array_fill(0, 20, $line)])->lines);

        try {
            CartRules::guestMove(['key' => self::MOVE, 'lines' => array_fill(0, 21, $line)]);
            self::fail('21 lines passed.');
        } catch (Refusal $refusal) {
            self::assertSame([400, "Those lines don't fit in your cart."], [$refusal->status, $refusal->title]);
        }
    }

    /**
     * @param Closure(array<string, mixed>): mixed $rule
     * @param array<string, mixed> $fields
     * @return list<array{field: string, code: string, detail: string}>
     */
    private static function problems(Closure $rule, array $fields): array
    {
        try {
            $rule($fields);
        } catch (Refusal $refusal) {
            self::assertSame(400, $refusal->status);

            return $refusal->problems;
        }

        self::fail('The fields passed.');
    }

    /**
     * @param list<array{field: string, code: string, detail: string}> $problems
     * @return list<array{string, string}>
     */
    private static function fieldsAndLines(array $problems): array
    {
        return array_map(static fn(array $problem): array => [$problem['field'], $problem['detail']], $problems);
    }
}
