<?php

declare(strict_types=1);

namespace TraceXact\Tests\Database;

use PDO;
use TraceXact\Data\Connection;
use TraceXact\Data\RateLimitBuckets;
use TraceXact\Security\Limit;
use TraceXact\Security\RateLimiter;
use TraceXact\Security\SigningSecret;
use TraceXact\Tests\Support\FakeClock;
use TraceXact\Tests\Support\Http;

/**
 * Every wait here is worked out by hand from the API's rate limits.
 */
final class RateLimiterTest extends DatabaseTestCase
{
    private const A = '192.0.2.1';
    private const B = '192.0.2.2';

    private FakeClock $clock;
    private bool $sweep = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new FakeClock();
        $this->sweep = false;
    }

    public function testRegisterTakesThreeAnHour(): void
    {
        self::assertSame([0, 0, 0, 3_600], $this->times(4, self::register(self::A)));
    }

    public function testRegisterTakesTenADay(): void
    {
        // Three tries in each of the first three hours and one in the fourth make 10.
        foreach ([0, 3_600, 3_600] as $step) {
            $this->clock->advance($step);
            self::assertSame([0, 0, 0], $this->times(3, self::register(self::A)));
        }

        $this->clock->advance(3_600);
        self::assertSame(0, $this->limiter()->take(self::register(self::A)));

        // The day started at 0. It's now 10,800 s in. That leaves 86,400 - 10,800 = 75,600 s.
        self::assertSame(75_600, $this->limiter()->take(self::register(self::A)));
    }

    public function testLogInTakesFiveAMinuteFromOneAddress(): void
    {
        self::assertSame([0, 0, 0, 0, 0, 60], $this->logIns(self::A, 6, 'a'));
    }

    public function testLogInTakesTwentyAnHourFromOneAddress(): void
    {
        // Five in each of minutes 0, 1, 2 and 3 make 20.
        foreach (['a', 'b', 'c', 'd'] as $i => $batch) {
            $this->clock->advance($i === 0 ? 0 : 60);
            self::assertSame([0, 0, 0, 0, 0], $this->logIns(self::A, 5, $batch));
        }

        // At minute 4 the minute window is new. The hour has 3,600 - 240 = 3,360 s left.
        $this->clock->advance(60);
        self::assertSame([3_360], $this->logIns(self::A, 1, 'e'));
    }

    public function testLogInTakesFiveTriesPerEmailInFifteenMinutes(): void
    {
        foreach (range(1, 5) as $n) {
            self::assertSame(0, $this->limiter()->take(self::logIn("192.0.2.{$n}", 'casey@example.test')));
        }

        self::assertSame(900, $this->limiter()->take(self::logIn('192.0.2.6', 'casey@example.test')));
    }

    public function testARefusedTryCountsNowhere(): void
    {
        foreach (range(1, 5) as $n) {
            $this->limiter()->take(self::logIn("192.0.2.{$n}", 'casey@example.test'));
        }

        // The sixth address is refused for Casey's email. Its own count stays at 0.
        self::assertSame(900, $this->limiter()->take(self::logIn('192.0.2.6', 'casey@example.test')));

        // Five more from it then go through. Only the sixth of those waits.
        self::assertSame([0, 0, 0, 0, 0, 60], $this->logIns('192.0.2.6', 6, 'other'));
    }

    public function testRefreshTakesTenAMinute(): void
    {
        self::assertSame([0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 60], $this->times(11, [[Limit::Refresh, self::A]]));
    }

    public function testHealthTakesSixtyAMinute(): void
    {
        $waits = $this->times(61, [[Limit::Health, self::A]]);

        self::assertSame(array_fill(0, 60, 0), array_slice($waits, 0, 60));
        self::assertSame(60, $waits[60]);
    }

    public function testAWaitIsRoundedUpToWholeSeconds(): void
    {
        $this->times(10, [[Limit::Refresh, self::A]]);

        // Half a second is left of the minute. It's said as 1 s.
        $this->clock->advance(59.5);
        self::assertSame(1, $this->limiter()->take([[Limit::Refresh, self::A]]));
    }

    public function testAWindowEndsExactlyOnTime(): void
    {
        $this->times(10, [[Limit::Refresh, self::A]]);

        $this->clock->advance(60);
        self::assertSame(0, $this->limiter()->take([[Limit::Refresh, self::A]]));
    }

    public function testAddressesAndLimitsCountApart(): void
    {
        $this->times(3, self::register(self::A));

        self::assertSame(0, $this->limiter()->take(self::register(self::B)));
        self::assertSame(0, $this->limiter()->take([[Limit::LogInMinute, self::A]]));
        self::assertSame(3_600, $this->limiter()->take(self::register(self::A)));
    }

    public function testRowsHoldOnlyAKeyedHash(): void
    {
        $this->limiter()->take([[Limit::Refresh, self::A]]);

        // This works the key out apart from the limiter. It's the HMAC-SHA256 of the window's name,
        // a newline and the address. The test secret of 32 zero bytes is its key.
        $expected = hash_hmac('sha256', "refresh-minute\n192.0.2.1", str_repeat("\0", 32));
        self::assertSame([strtoupper($expected)], self::column('SELECT HEX(bucket) FROM rate_limits'));
        self::assertSame([1], self::column('SELECT tries FROM rate_limits'));
    }

    public function testASweepDeletesRowsWhoseDayEndedOverADayAgo(): void
    {
        $this->insertRow('old', '2029-12-30 11:59:59.999');
        $this->insertRow('kept', '2029-12-30 12:00:00.000');
        $this->sweep = true;

        // The clock reads 2030-01-01 12:00. Two days before is 2029-12-30 12:00. A row from
        // before that goes. A row from exactly then stays.
        $this->limiter()->take([[Limit::Refresh, self::A]]);

        $left = self::column('SELECT window_start FROM rate_limits ORDER BY window_start');
        self::assertSame(['2029-12-30 12:00:00.000', '2030-01-01 12:00:00.000'], $left);
    }

    public function testWithoutASweepOldRowsStay(): void
    {
        $this->insertRow('old', '2020-01-01 00:00:00.000');

        $this->limiter()->take([[Limit::Refresh, self::A]]);

        self::assertSame(2, self::rowCount('rate_limits'));
    }

    /**
     * @param list<array{Limit, string}> $tries
     * @return list<int> It holds the wait after each try.
     */
    private function times(int $count, array $tries): array
    {
        $waits = [];

        for ($i = 0; $i < $count; $i++) {
            $waits[] = $this->limiter()->take($tries);
        }

        return $waits;
    }

    /**
     * @return list<int>
     */
    private function logIns(string $address, int $count, string $batch): array
    {
        $waits = [];

        for ($i = 0; $i < $count; $i++) {
            $waits[] = $this->limiter()->take(self::logIn($address, "{$batch}{$i}@example.test"));
        }

        return $waits;
    }

    /**
     * @return list<array{Limit, string}>
     */
    private static function register(string $address): array
    {
        return [[Limit::RegisterHour, $address], [Limit::RegisterDay, $address]];
    }

    /**
     * @return list<array{Limit, string}>
     */
    private static function logIn(string $address, string $email): array
    {
        return [[Limit::LogInMinute, $address], [Limit::LogInHour, $address], [Limit::LogInEmail, $email]];
    }

    public function testALimiterThatIsOffCountsNothing(): void
    {
        for ($i = 1; $i <= 10; $i++) {
            self::assertSame(0, $this->limiter(false)->take(self::register('192.0.2.9')));
        }

        self::assertSame(0, self::rowCount('rate_limits'));
    }

    private function insertRow(string $name, string $start): void
    {
        self::db()->prepare('INSERT INTO rate_limits (bucket, window_start, tries) VALUES (?, ?, 1)')
            ->execute([hash('sha256', $name, true), $start]);
    }

    private function limiter(bool $isOn = true): RateLimiter
    {
        $db = new Connection(static fn(): PDO => self::db());

        return new RateLimiter(
            $db,
            new RateLimitBuckets($db),
            SigningSecret::fromBase64(Http::TEST_SECRET),
            $this->clock,
            fn(): bool => $this->sweep,
            $isOn,
        );
    }
}
