<?php

declare(strict_types=1);

namespace TraceXact\Tests\Unit;

use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TraceXact\Http\Refusal;
use TraceXact\Services\ContentRules;

/**
 * Every limit is counted in characters. A four-byte character counts as one.
 */
final class ContentRulesTest extends TestCase
{
    private const WIDE = "\u{1F600}";

    /**
     * @return iterable<string, array{Closure(array<string, mixed>): mixed, array<string, mixed>, string, int}>
     */
    public static function textLimits(): iterable
    {
        $item = static fn(array $f): mixed => ContentRules::catalogChange($f);
        $piece = static fn(array $f): mixed => ContentRules::portfolioFields($f);
        $staff = static fn(array $f): mixed => ContentRules::staffFields($f);
        $about = static fn(array $f): mixed => ContentRules::aboutText($f);
        $itemOk = ['name' => 'Coaster', 'description' => 'Oak.', 'price_cents' => 1200];
        $pieceOk = ['title' => 'Sign', 'description' => '', 'position' => 1];
        $staffOk = ['name' => 'Ana', 'job' => 'Helper', 'about' => 'She helps.', 'position' => 1];

        yield 'item name' => [$item, $itemOk, 'name', 40];
        yield 'item description' => [$item, $itemOk, 'description', 400];
        yield 'piece title' => [$piece, $pieceOk, 'title', 60];
        yield 'piece description' => [$piece, $pieceOk, 'description', 400];
        yield 'staff name' => [$staff, $staffOk, 'name', 60];
        yield 'staff job' => [$staff, $staffOk, 'job', 40];
        yield 'staff about' => [$staff, $staffOk, 'about', 300];
        yield 'about text' => [$about, ['text' => 'x'], 'text', 2000];
    }

    /**
     * @param Closure(array<string, mixed>): mixed $rule
     * @param array<string, mixed> $fields
     */
    #[DataProvider('textLimits')]
    public function testEachTextPassesAtItsLimitAndFailsOneOver(Closure $rule, array $fields, string $field, int $max): void
    {
        $rule([$field => str_repeat(self::WIDE, $max)] + $fields);

        $problems = self::problems($rule, [$field => str_repeat(self::WIDE, $max + 1)] + $fields);

        self::assertSame([['field' => $field, 'code' => 'too_long', 'detail' => "Use at most {$max} characters."]], $problems);
    }

    /**
     * @return iterable<string, array{int|float|string|bool, bool}>
     */
    public static function prices(): iterable
    {
        yield 'one cent' => [1, true];
        yield '100,000 cents' => [100_000, true];
        yield 'zero' => [0, false];
        yield 'one over' => [100_001, false];
        yield 'a fraction' => [12.5, false];
        yield 'a whole number as a float' => [1200.0, false];
        yield 'text' => ['1200', false];
        yield 'true' => [true, false];
    }

    #[DataProvider('prices')]
    public function testAPriceIsWholeCentsFrom1To100000(int|float|string|bool $price, bool $passes): void
    {
        $fields = ['name' => 'Coaster', 'description' => 'Oak.', 'price_cents' => $price];

        if ($passes) {
            self::assertSame($price, ContentRules::catalogChange($fields)['price_cents']);

            return;
        }

        self::assertSame(
            [['field' => 'price_cents', 'code' => 'invalid', 'detail' => 'Use whole cents from 1 to 100,000.']],
            self::problems(static fn(array $f): mixed => ContentRules::catalogChange($f), $fields),
        );
    }

    /**
     * @return iterable<string, array{int|string, bool}>
     */
    public static function positions(): iterable
    {
        yield '1' => [1, true];
        yield '999' => [999, true];
        yield '0' => [0, false];
        yield '1000' => [1000, false];
        yield 'text' => ['1', false];
    }

    #[DataProvider('positions')]
    public function testAPositionIsAWholeNumberFrom1To999(int|string $position, bool $passes): void
    {
        $fields = ['title' => 'Sign', 'description' => '', 'position' => $position];

        if ($passes) {
            self::assertSame($position, ContentRules::portfolioFields($fields)['position']);

            return;
        }

        self::assertSame(
            [['field' => 'position', 'code' => 'invalid', 'detail' => 'Use a whole number from 1 to 999.']],
            self::problems(static fn(array $f): mixed => ContentRules::portfolioFields($f), $fields),
        );
    }

    public function testAOneLineFieldBecomesOneLine(): void
    {
        $fields = ContentRules::staffFields([
            'name' => "  Ana \n\t Demo  ",
            'job' => 'Helper',
            'about' => 'She helps.',
            'position' => 1,
        ]);

        self::assertSame('Ana Demo', $fields['name']);
    }

    public function testALongFieldKeepsItsLineBreaks(): void
    {
        self::assertSame("First line.\n\nThird line.", ContentRules::aboutText(['text' => "\r\n  First line.\r\n\rThird line.  \n"]));
    }

    public function testALongFieldStoresUnicodeLineBreaksAsOne(): void
    {
        self::assertSame("One.\nTwo.\nThree.", ContentRules::aboutText(['text' => "One.\u{2028}Two.\u{2029}Three."]));
    }

    public function testAOneLineFieldTurnsUnicodeLineBreaksIntoASpace(): void
    {
        $fields = ContentRules::catalogChange(
            ['name' => "Oak\u{2028}coaster\u{2029}set", 'description' => 'Oak.', 'price_cents' => 1200],
        );

        self::assertSame('Oak coaster set', $fields['name']);
    }

    public function testOtherControlCharactersAreRefused(): void
    {
        self::assertSame(
            [['field' => 'text', 'code' => 'invalid', 'detail' => 'Use letters, numbers, spaces, line breaks and punctuation.']],
            self::problems(static fn(array $f): mixed => ContentRules::aboutText($f), ['text' => "Bell\u{0007}here."]),
        );
        self::assertSame(
            [['field' => 'job', 'code' => 'invalid', 'detail' => 'Use letters, numbers, spaces and punctuation.']],
            self::problems(
                static fn(array $f): mixed => ContentRules::staffFields($f),
                ['name' => 'Ana', 'job' => "Help\u{0007}er", 'about' => 'She helps.', 'position' => 1],
            ),
        );
    }

    public function testATabInLongTextBecomesASpace(): void
    {
        self::assertSame("Tab here.\nNext line.", ContentRules::aboutText(['text' => "Tab\there.\nNext line."]));
    }

    public function testAnEmptyPortfolioDescriptionIsKept(): void
    {
        self::assertSame('', ContentRules::portfolioFields(['title' => 'Sign', 'description' => '   ', 'position' => 1])['description']);
    }

    public function testEveryMissingFieldIsNamedAtOnce(): void
    {
        self::assertSame([
            ['field' => 'name', 'code' => 'missing', 'detail' => 'Write a name.'],
            ['field' => 'job', 'code' => 'missing', 'detail' => 'Write a job.'],
            ['field' => 'about', 'code' => 'missing', 'detail' => 'Write about them.'],
            ['field' => 'position', 'code' => 'missing', 'detail' => 'Write a position.'],
        ], self::problems(static fn(array $f): mixed => ContentRules::staffFields($f), []));

        self::assertSame([
            ['field' => 'name', 'code' => 'missing', 'detail' => 'Write a name.'],
            ['field' => 'description', 'code' => 'missing', 'detail' => 'Write a description.'],
            ['field' => 'price_cents', 'code' => 'missing', 'detail' => 'Write a price.'],
        ], self::problems(static fn(array $f): mixed => ContentRules::catalogChange($f), ['name' => ' ', 'description' => '']));

        self::assertSame([
            ['field' => 'title', 'code' => 'missing', 'detail' => 'Write a title.'],
            ['field' => 'description', 'code' => 'missing', 'detail' => 'Write a description.'],
            ['field' => 'position', 'code' => 'missing', 'detail' => 'Write a position.'],
        ], self::problems(static fn(array $f): mixed => ContentRules::portfolioFields($f), []));

        self::assertSame(
            [['field' => 'text', 'code' => 'missing', 'detail' => 'Write the text.']],
            self::problems(static fn(array $f): mixed => ContentRules::aboutText($f), ['text' => "\n"]),
        );
    }

    public function testTextMustBeText(): void
    {
        self::assertSame(
            [['field' => 'text', 'code' => 'invalid', 'detail' => 'Write this as text.']],
            self::problems(static fn(array $f): mixed => ContentRules::aboutText($f), ['text' => 5]),
        );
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
}
