<?php

declare(strict_types=1);

namespace TraceXact\Tests\Database;

use TraceXact\Tests\Support\Answer;
use TraceXact\Tests\Support\FakeStripe;

final class MockPaymentTest extends PaymentTestCase
{
    public function testTheAddressLeadsToTheShopsOwnPage(): void
    {
        $this->addLine();

        $url = $this->checkOut()->json()['payment_url'];

        self::assertIsString($url);
        self::assertStringStartsWith('http://localhost:8080/pay/', $url);
    }

    public function testThePageGetsTheOrdersLines(): void
    {
        $this->addLine('Happy 30', 2);
        $id = $this->session();

        self::assertSame([
            'id' => $id,
            'status' => 'pending',
            'lines' => [['name' => 'Coaster', 'text' => 'Happy 30', 'quantity' => 2, 'price_cents' => 1200]],
            'delivery_cents' => 500,
            'total_cents' => 2900,
            'expires_at' => '2030-01-01T12:30:00+00:00',
        ], $this->read($id)->json());
    }

    public function testPayMarksTheOrderPaidAndEmptiesTheCart(): void
    {
        $this->addLine();
        $id = $this->session();
        $this->clock->advance(5);

        $answer = $this->press($id, 'pay');

        self::assertSame([200, ['status' => 'paid']], [$answer->status, $answer->json()]);
        self::assertSame(
            ['status' => 'paid', 'paid_at' => '2030-01-01 12:00:05.000'],
            self::row('SELECT status, paid_at FROM orders'),
        );
        self::assertSame([], $this->cart());
        self::assertSame(["{$id}.paid"], self::column('SELECT event_id FROM handled_events'));
    }

    public function testOnlyWhatWasOrderedLeavesTheCart(): void
    {
        $this->addLine('Happy 30', 2);
        $this->addLine('Room 4');
        $id = $this->session();
        $this->addLine('Happy 30', 3);
        $this->addLine('Later');
        $this->addLine('Room 4', 1, self::PLAQUE);

        $this->press($id, 'pay');

        self::assertSame([['Happy 30', 3], ['Later', 1], ['Room 4', 1]], $this->cart());
    }

    public function testPayTwiceGetsTheSameAnswerAndSettlesOnce(): void
    {
        $this->addLine();
        $id = $this->session();
        $this->press($id, 'pay');
        $this->addLine();
        $this->wait(3600);

        $again = $this->press($id, 'pay');

        self::assertSame([200, ['status' => 'paid']], [$again->status, $again->json()]);
        self::assertSame([['Happy 30', 1]], $this->cart());
        self::assertSame('2030-01-01 12:00:00.000', self::column('SELECT paid_at FROM orders')[0]);
    }

    public function testDeclineLeavesTheCart(): void
    {
        $this->addLine();
        $id = $this->session();

        $first = $this->press($id, 'decline');
        $again = $this->press($id, 'decline');
        $late = $this->press($id, 'pay');

        self::assertSame([200, ['status' => 'failed']], [$first->status, $first->json()]);
        self::assertSame([200, ['status' => 'failed']], [$again->status, $again->json()]);
        self::assertSame([409, 'This payment is over.'], [$late->status, $late->json()['title']]);
        self::assertSame(['failed'], self::statuses());
        self::assertSame(["{$id}.failed"], self::column('SELECT event_id FROM handled_events'));
        self::assertSame([['Happy 30', 1]], $this->cart());
    }

    public function testDeclineAfterPayChangesNothing(): void
    {
        $this->addLine();
        $id = $this->session();
        $this->press($id, 'pay');

        self::assertSame(['status' => 'paid'], $this->press($id, 'decline')->json());
        self::assertSame(['paid'], self::statuses());
    }

    public function testASessionTakesAPaymentFor30Minutes(): void
    {
        $this->addLine();
        $id = $this->session();
        $this->wait(1800);
        self::assertSame(200, $this->press($id, 'pay')->status);

        $this->addLine();
        $id = $this->session();
        $this->wait(1800.001);
        self::assertSame(409, $this->press($id, 'pay')->status);
        self::assertSame(['paid', 'expired'], self::statuses());
        self::assertSame([['Happy 30', 1]], $this->cart());
    }

    public function testReadingARunOutSessionExpiresItsOrder(): void
    {
        $this->addLine();
        $id = $this->session();
        $this->wait(1801);

        self::assertSame('expired', $this->read($id)->json()['status']);
        self::assertSame(['expired'], self::statuses());
    }

    public function testAnotherAccountsSessionGets404AndStays(): void
    {
        $this->addLine();
        $id = $this->session();
        $owner = $this->token;

        foreach (['customer', 'staff', 'admin'] as $role) {
            $this->token = $this->tokenFor($role);
            self::assertSame(404, $this->read($id)->status);
            self::assertSame(404, $this->press($id, 'pay')->status);
            self::assertSame(404, $this->press($id, 'decline')->status);
        }

        $this->token = $owner;
        self::assertSame('pending', $this->read($id)->json()['status']);
    }

    public function testAnUnknownSessionGets404(): void
    {
        $malformed = ['one', '%C3%A9', '%F0%9F%98%80', '%FF', str_repeat('a', 300), strtoupper(self::COASTER)];

        foreach ([self::COASTER, ...$malformed] as $id) {
            self::assertSame(404, $this->read($id)->status, $id);
            self::assertSame(404, $this->press($id, 'pay')->status, $id);
            self::assertSame(404, $this->press($id, 'decline')->status, $id);
        }
    }

    public function testTheMocksRoutesAreGoneWhileStripeIsOn(): void
    {
        $this->addLine();
        $id = $this->session();
        $this->stripe = new FakeStripe();

        self::assertSame(404, $this->read($id)->status);
        self::assertSame(404, $this->press($id, 'pay')->status);
        self::assertSame(['pending'], self::statuses());
    }

    private function read(string $id): Answer
    {
        return $this->asAccount('GET', "/api/payments/mock/{$id}", $this->token);
    }

    private function press(string $id, string $button): Answer
    {
        return $this->asAccount('POST', "/api/payments/mock/{$id}/{$button}", $this->token);
    }
}
