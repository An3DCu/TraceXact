<?php

declare(strict_types=1);

namespace TraceXact\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TraceXact\Payments\BadSignature;
use TraceXact\Payments\MockSignature;
use TraceXact\Tests\Support\FakeClock;

final class MockSignatureTest extends TestCase
{
    private const BODY = '{"id":"one"}';

    // Python's hmac module worked this out for 32 bytes of 1 at 2030-01-01 12:00:00.
    private const SIGNED = 't=1893499200,v1=ab9474e2cef02e285dcd57485833aa00d2425768ebff9e0d7da755715c476bd9';

    private FakeClock $clock;
    private MockSignature $signature;

    protected function setUp(): void
    {
        $this->clock = new FakeClock();
        $this->signature = new MockSignature(str_repeat("\x01", 32), $this->clock);
    }

    public function testTheSignatureCoversTheTimeAndTheBody(): void
    {
        self::assertSame(self::SIGNED, $this->signature->sign(self::BODY));
    }

    public function testAnEventPassesFor5Minutes(): void
    {
        $this->clock->advance(300);
        $this->signature->check(self::BODY, self::SIGNED);
        $this->clock->advance(-600);
        $this->signature->check(self::BODY, self::SIGNED);

        $this->clock->advance(601);
        $this->expectException(BadSignature::class);
        $this->signature->check(self::BODY, self::SIGNED);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function forged(): iterable
    {
        yield 'another body' => ['{"id":"two"}', self::SIGNED];
        yield 'another time' => [self::BODY, str_replace('200,', '201,', self::SIGNED)];
        yield 'nothing' => [self::BODY, ''];
        yield 'no hash' => [self::BODY, 't=1893499200,v1='];
        yield 'no time' => [self::BODY, substr(self::SIGNED, 13)];
        yield 'a line break after it' => [self::BODY, self::SIGNED . "\n"];
        yield 'a hash without the secret' => [
            self::BODY,
            't=1893499200,v1=' . hash_hmac('sha256', '1893499200.' . self::BODY, ''),
        ];
    }

    #[DataProvider('forged')]
    public function testAForgedEventIsRefused(string $body, string $signature): void
    {
        $this->expectException(BadSignature::class);
        $this->signature->check($body, $signature);
    }
}
