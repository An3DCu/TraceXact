<?php

declare(strict_types=1);

namespace TraceXact\Tests\Database;

use PHPUnit\Framework\Attributes\DataProvider;
use TraceXact\Ids\UuidV7;
use TraceXact\Payments\MockSignature;
use TraceXact\Tests\Support\Answer;
use TraceXact\Tests\Support\FakeStripe;

final class WebhookTest extends PaymentTestCase
{
    public function testASignedMockEventMarksTheOrderPaid(): void
    {
        $this->addLine();
        $body = self::mockEvent($this->session(), 1700);

        $answer = $this->mock($body);

        self::assertSame([204, ''], [$answer->status, $answer->body]);
        self::assertSame(['paid'], self::statuses());
    }

    public function testAForgedEventChangesNothing(): void
    {
        $this->addLine();
        $body = self::mockEvent($this->session(), 1700);

        foreach (['', 't=1893499200,v1=' . str_repeat('a', 64)] as $signature) {
            $answer = $this->event($body, ['Mock-Signature' => $signature]);
            self::assertSame([400, "The signature doesn't match."], [$answer->status, $answer->json()['title']]);
        }

        $stripe = $this->event($body, ['Stripe-Signature' => FakeStripe::sign($body)]);
        self::assertSame(400, $stripe->status);
        self::assertSame(['pending'], self::statuses());
        self::assertSame(0, self::rowCount('handled_events'));
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function wrongAmounts(): iterable
    {
        yield 'too little' => [1, 'eur'];
        yield 'too much' => [1701, 'eur'];
        yield 'another currency' => [1700, 'usd'];
    }

    #[DataProvider('wrongAmounts')]
    public function testAWrongAmountLeavesTheOrder(int $amount, string $currency): void
    {
        $this->addLine();
        $body = self::mockEvent($this->session(), $amount, $currency);
        $bytes = self::column('SELECT id FROM orders')[0];
        self::assertIsString($bytes);
        $id = UuidV7::toText($bytes);

        $log = self::logged(fn(): Answer => $this->mock($body), 204);

        self::assertStringContainsString("An event for order {$id} has the wrong amount or currency.", $log);
        self::assertSame(['pending'], self::statuses());
        self::assertSame([['Happy 30', 1]], $this->cart());
    }

    #[DataProvider('wrongAmounts')]
    public function testAWrongAmountCantEndAnOrderEither(int $amount, string $currency): void
    {
        $this->addLine();
        $failed = str_replace('paid', 'failed', self::mockEvent($this->session(), $amount, $currency));

        self::logged(fn(): Answer => $this->mock($failed), 204);

        self::assertSame(['pending'], self::statuses());
    }

    public function testARepeatIsNotEvenLookedAt(): void
    {
        $this->addLine();
        $body = self::mockEvent($this->session(), 1);
        self::assertNotSame('', self::logged(fn(): Answer => $this->mock($body), 204));

        self::assertSame('', self::logged(fn(): Answer => $this->mock($body), 204));
    }

    public function testAnUnknownSessionAndAnUnusedEventGet204(): void
    {
        self::assertSame(204, $this->mock(self::mockEvent(self::COASTER, 1700))->status);
        self::assertSame(204, $this->mock('{"type":"payment.refunded"}')->status);
        self::assertSame(204, $this->mock('not json')->status);
        self::assertSame(0, self::rowCount('handled_events'));
    }

    public function testEveryRequestCountsToward60AMinute(): void
    {
        for ($i = 1; $i <= 60; $i++) {
            self::assertSame(400, $this->event('{}', [])->status);
        }

        self::assertSame(429, $this->mock('{}')->status);
        self::assertSame(204, $this->mock('{}', '192.0.2.77')->status);
        $this->clock->advance(60);
        self::assertSame(204, $this->mock('{}')->status);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function stripeEvents(): iterable
    {
        yield 'completed and paid' => ['checkout.session.completed', 'paid', 'paid'];
        yield 'completed and unpaid' => ['checkout.session.completed', 'unpaid', 'pending'];
        yield 'paid later' => ['checkout.session.async_payment_succeeded', 'paid', 'paid'];
        yield 'failed later' => ['checkout.session.async_payment_failed', 'unpaid', 'failed'];
        yield 'expired' => ['checkout.session.expired', 'unpaid', 'expired'];
        yield 'another event' => ['charge.succeeded', 'paid', 'pending'];
    }

    #[DataProvider('stripeEvents')]
    public function testAStripeEventSetsTheStatus(string $type, string $payment, string $status): void
    {
        $this->stripe = new FakeStripe();
        $this->addLine();
        $this->session();
        $body = FakeStripe::event($type, [
            'id' => 'cs_test_1',
            'payment_status' => $payment,
            'amount_total' => 1700,
        ]);

        self::assertSame(204, $this->stripeEvent($body)->status);
        self::assertSame([$status], self::statuses());
        self::assertSame($status === 'paid' ? [] : [['Happy 30', 1]], $this->cart());
    }

    public function testARepeatedStripeEventCountsOnce(): void
    {
        $this->stripe = new FakeStripe();
        $this->addLine();
        $this->session();
        $body = FakeStripe::event('checkout.session.completed', [
            'id' => 'cs_test_1',
            'payment_status' => 'paid',
            'amount_total' => 1700,
        ]);
        $this->stripeEvent($body);
        $this->addLine();

        self::assertSame(204, $this->stripeEvent($body)->status);
        self::assertSame([['Happy 30', 1]], $this->cart());
        self::assertSame(1, self::rowCount('handled_events'));
    }

    public function testAPaidEventCountsAfterTheOrderExpired(): void
    {
        $this->stripe = new FakeStripe();
        $this->addLine();
        $this->session();
        $this->session();
        self::assertSame(['expired', 'pending'], self::statuses());

        $this->stripeEvent(FakeStripe::event('checkout.session.completed', [
            'id' => 'cs_test_1',
            'payment_status' => 'paid',
            'amount_total' => 1700,
        ]));

        self::assertSame(['paid', 'pending'], self::statuses());
    }

    public function testAnOldOrForgedStripeEventIsRefusedAndNotLogged(): void
    {
        $this->stripe = new FakeStripe();
        $body = FakeStripe::event('checkout.session.completed', ['id' => 'cs_test_1', 'payment_status' => 'paid']);

        $log = self::logged(
            fn(): Answer => $this->event($body, ['Stripe-Signature' => FakeStripe::sign($body, 301)]),
            400,
        );
        $log .= self::logged(
            fn(): Answer => $this->event($body, ['Stripe-Signature' => FakeStripe::sign('{}')]),
            400,
        );

        self::assertSame('', $log);
        self::assertSame(204, $this->event($body, ['Stripe-Signature' => FakeStripe::sign($body, 290)])->status);
    }

    private static function mockEvent(string $sessionId, int $amount, string $currency = 'eur'): string
    {
        return json_encode([
            'id' => "{$sessionId}.paid",
            'type' => 'payment.paid',
            'session_id' => $sessionId,
            'amount_cents' => $amount,
            'currency' => $currency,
        ], JSON_THROW_ON_ERROR);
    }

    private function mock(string $body, string $address = '192.0.2.1'): Answer
    {
        $signature = new MockSignature(str_repeat("\x01", 32), $this->clock);

        return $this->event($body, ['Mock-Signature' => $signature->sign($body)], $address);
    }

    private function stripeEvent(string $body): Answer
    {
        return $this->event($body, ['Stripe-Signature' => FakeStripe::sign($body)]);
    }

    /**
     * @param array<string, string> $headers
     */
    private function event(string $body, array $headers, string $address = '192.0.2.1'): Answer
    {
        return $this->send(
            'POST',
            '/api/payments/webhook',
            $headers + ['Content-Type' => 'application/json; charset=utf-8'],
            $body,
            address: $address,
        );
    }
}
