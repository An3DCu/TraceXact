<?php

declare(strict_types=1);

namespace TraceXact\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use TraceXact\Ids\UuidV7;

final class UuidV7Test extends TestCase
{
    /**
     * RFC 9562's example time is 0x017F22E279B0 milliseconds. That's February 22, 2022 at 19:22:22
     * UTC.
     */
    public function testTheFirstSixBytesAreTheTime(): void
    {
        $id = UuidV7::generate(0x017F22E279B0);

        self::assertSame('017f22e279b0', bin2hex(substr($id, 0, 6)));
    }

    public function testTheVersionIsSeven(): void
    {
        for ($i = 0; $i < 200; $i++) {
            self::assertSame('7', UuidV7::toText(UuidV7::generate())[14]);
        }
    }

    public function testTheVariantBitsAreOneZero(): void
    {
        for ($i = 0; $i < 200; $i++) {
            self::assertSame(0x80, ord(UuidV7::generate()[8]) & 0xC0);
        }
    }

    public function testALaterMillisecondSortsAfter(): void
    {
        $earlier = UuidV7::generate(1_000_000);
        $later = UuidV7::generate(1_000_001);

        self::assertLessThan(0, strcmp($earlier, $later));
    }

    public function testIdsInTheSameMillisecondDiffer(): void
    {
        $ids = [];

        for ($i = 0; $i < 1000; $i++) {
            $ids[] = UuidV7::generate(1_000_000);
        }

        self::assertCount(1000, array_unique($ids));
    }

    public function testTheTextFormIsLowerCaseHexInFiveGroups(): void
    {
        self::assertMatchesRegularExpression(
            '/^017f22e2-79b0-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
            UuidV7::toText(UuidV7::generate(0x017F22E279B0)),
        );
    }

    public function testATimeBeyond48BitsIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        UuidV7::generate(2 ** 48);
    }

    public function testTextNeedsSixteenBytes(): void
    {
        $this->expectException(InvalidArgumentException::class);

        UuidV7::toText('short');
    }

    public function testTheTextFormTurnsBackIntoTheSameBytes(): void
    {
        $bytes = UuidV7::generate();

        self::assertSame($bytes, UuidV7::fromText(UuidV7::toText($bytes)));
    }

    public function testTheTextFormIsReadByHand(): void
    {
        self::assertSame(
            '017f22e279b07cc398c4dc0c0c07398f',
            bin2hex(UuidV7::fromText('017f22e2-79b0-7cc3-98c4-dc0c0c07398f')),
        );
    }

    public function testOtherTextIsRefused(): void
    {
        $texts = [
            '017F22E2-79B0-7CC3-98C4-DC0C0C07398F',
            '017f22e279b07cc398c4dc0c0c07398f',
            '',
            "017f22e2-79b0-7cc3-98c4-dc0c0c07398f\n",
        ];

        foreach ($texts as $text) {
            try {
                UuidV7::fromText($text);
                self::fail("{$text} was read as a UUID.");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
