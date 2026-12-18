<?php

declare(strict_types=1);

namespace TraceXact\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TraceXact\Services\AccountRules;
use TraceXact\Services\NewAccount;
use TraceXact\Http\Refusal;

final class AccountRulesTest extends TestCase
{
    private const GOOD = ['email' => 'casey@example.test', 'password' => 'correct horse', 'name' => 'Casey Demo'];

    public function testGoodFieldsPass(): void
    {
        $account = AccountRules::newAccount(self::GOOD);

        self::assertSame('casey@example.test', $account->email);
        self::assertSame('correct horse', $account->password);
        self::assertSame('Casey Demo', $account->name);
    }

    public function testTheEmailIsTrimmedAndLowercased(): void
    {
        $account = AccountRules::newAccount(['email' => "  Casey@Example.TEST\t"] + self::GOOD);

        self::assertSame('casey@example.test', $account->email);
    }

    public function testTheNameIsTrimmedWithSingleSpacesInside(): void
    {
        $account = AccountRules::newAccount(['name' => "  Casey \t  Demo  "] + self::GOOD);

        self::assertSame('Casey Demo', $account->name);
    }

    public function testANameWithAControlCharacterIsRefused(): void
    {
        try {
            AccountRules::newAccount(['name' => "Casey\x07Demo"] + self::GOOD);
            self::fail('A control character went through.');
        } catch (Refusal $refusal) {
            self::assertSame(
                [['field' => 'name', 'code' => 'invalid', 'detail' => 'Use letters, numbers, spaces and punctuation.']],
                $refusal->problems,
            );
        }
    }

    public function testTabsAndLineBreaksInANameBecomeSpaces(): void
    {
        $account = AccountRules::newAccount(['name' => "Casey\t\r\nDemo"] + self::GOOD);

        self::assertSame('Casey Demo', $account->name);
    }

    public function testThePasswordIsNeverTrimmed(): void
    {
        $account = AccountRules::newAccount(['password' => '  spaced out  '] + self::GOOD);

        self::assertSame('  spaced out  ', $account->password);
    }

    /**
     * @return iterable<string, array{string, int, ?string}>
     */
    public static function lengths(): iterable
    {
        // Each limit is checked on both sides. The lengths count characters.
        yield 'password of 7' => ['password', 7, 'too_short'];
        yield 'password of 8' => ['password', 8, null];
        yield 'password of 128' => ['password', 128, null];
        yield 'password of 129' => ['password', 129, 'too_long'];
        yield 'name of 60' => ['name', 60, null];
        yield 'name of 61' => ['name', 61, 'too_long'];
    }

    #[DataProvider('lengths')]
    public function testLengthLimits(string $field, int $length, ?string $code): void
    {
        $problems = self::problems([$field => str_repeat('a', $length)] + self::GOOD);

        self::assertSame($code === null ? [] : [$field => $code], $problems);
    }

    public function testAnEmojiCountsAsOneCharacter(): void
    {
        // An emoji is one character and 4 bytes. Counted in bytes, 2 emoji would pass the minimum
        // as 8 bytes. 128 emoji are 512 bytes and would fail the maximum.
        self::assertSame(
            ['password' => 'too_short'],
            self::problems(['password' => str_repeat('🔥', 2)] + self::GOOD),
        );
        self::assertSame([], self::problems(['password' => str_repeat('🔥', 128)] + self::GOOD));
        self::assertSame(
            ['password' => 'too_long'],
            self::problems(['password' => str_repeat('🔥', 129)] + self::GOOD),
        );
    }

    public function testAnEmailOf254CharactersPassesAnd255DoNot(): void
    {
        // 241 letters and '@example.test' make 241 + 13 = 254 characters. One more letter makes
        // 255.
        $local = str_repeat('a', 241);

        self::assertSame([], self::problems(['email' => $local . '@example.test'] + self::GOOD));
        self::assertSame(
            ['email' => 'too_long'],
            self::problems(['email' => $local . 'a@example.test'] + self::GOOD),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badEmails(): iterable
    {
        yield 'no @' => ['casey.example.test'];
        yield 'two @' => ['casey@home@example.test'];
        yield 'no dot after the @' => ['casey@localhost'];
        yield 'a dot only before the @' => ['casey.demo@localhost'];
        yield 'nothing before the @' => ['@example.test'];
        yield 'nothing after the dot' => ['casey@example.'];
        yield 'a space inside' => ['casey demo@example.test'];
        yield 'a tab inside' => ["casey\t@example.test"];
        yield 'a line break inside' => ["casey@example.test\r\nBcc: x@example.test"];
        yield 'a control character' => ["casey\x07@example.test"];
    }

    #[DataProvider('badEmails')]
    public function testAnEmailNeedsOneAtWithADotAfterIt(string $email): void
    {
        self::assertSame(['email' => 'invalid'], self::problems(['email' => $email] + self::GOOD));
    }

    public function testEveryWrongFieldIsNamedAtOnce(): void
    {
        try {
            AccountRules::newAccount(['password' => 5, 'name' => '   ', 'role' => 'admin']);
            self::fail('Wrong fields went through.');
        } catch (Refusal $refusal) {
            self::assertSame(400, $refusal->status);
            self::assertSame([
                ['field' => 'email', 'code' => 'missing', 'detail' => 'Write an email.'],
                ['field' => 'password', 'code' => 'invalid', 'detail' => 'Write this as text.'],
                ['field' => 'name', 'code' => 'missing', 'detail' => 'Write a name.'],
                ['field' => 'role', 'code' => 'unknown', 'detail' => "This field isn't used here."],
            ], $refusal->problems);
        }
    }

    public function testTheDetailsNeverRepeatWhatWasSent(): void
    {
        try {
            AccountRules::newAccount([
                'email' => 'secret-probe',
                'password' => 'secret',
                'name' => str_repeat('n', 61),
            ]);
            self::fail('Wrong fields went through.');
        } catch (Refusal $refusal) {
            $text = json_encode($refusal->problems, JSON_THROW_ON_ERROR);

            self::assertStringNotContainsString('secret', $text);
            self::assertStringNotContainsString('nnn', $text);
        }
    }

    public function testARoleFieldIsRefusedByName(): void
    {
        // The role must never come from the register body.
        self::assertSame(['role' => 'unknown'], self::problems(['role' => 'admin'] + self::GOOD));
    }

    public function testLogInNeedsBothFieldsAndNothingElse(): void
    {
        try {
            AccountRules::logIn(['email' => ' ', 'name' => 'x']);
            self::fail('Wrong fields went through.');
        } catch (Refusal $refusal) {
            self::assertSame([
                ['field' => 'email', 'code' => 'missing', 'detail' => 'Write an email.'],
                ['field' => 'password', 'code' => 'missing', 'detail' => 'Write a password.'],
                ['field' => 'name', 'code' => 'unknown', 'detail' => "This field isn't used here."],
            ], $refusal->problems);
        }
    }

    public function testLogInLowercasesTheEmailAndKeepsAnyPasswordLength(): void
    {
        $fields = AccountRules::logIn(['email' => ' Casey@Example.test ', 'password' => 'x']);

        self::assertSame(['email' => 'casey@example.test', 'password' => 'x'], $fields);
    }

    public function testADumpHidesThePassword(): void
    {
        $dump = print_r(new NewAccount('casey@example.test', 'correct horse', 'Casey'), true);

        self::assertStringNotContainsString('correct horse', $dump);
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, string> It holds each wrong field with its code.
     */
    private static function problems(array $fields): array
    {
        try {
            AccountRules::newAccount($fields);

            return [];
        } catch (Refusal $refusal) {
            return array_column($refusal->problems, 'code', 'field');
        }
    }
}
