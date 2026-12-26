<?php

declare(strict_types=1);

namespace TraceXact\Tests\Database;

use PHPUnit\Framework\Attributes\DataProvider;

final class CheckoutTest extends PaymentTestCase
{
    public function testAnOrderKeepsItsOwnCopy(): void
    {
        $this->addLine('Happy 30', 3);
        $this->addLine('Room 4', 1, self::PLAQUE);

        $answer = $this->checkOut();
        self::db()->exec("UPDATE catalog_items SET name = 'Round coaster', price_cents = 9900 WHERE name = 'Coaster'");

        self::assertSame(201, $answer->status);
        self::assertSame(['order_id', 'payment_url'], array_keys($answer->json()));
        // 3 * 1,200 + 3,900 + 500 = 8,000.
        self::assertSame([
            'status' => 'pending',
            'provider' => 'mock',
            'delivery_cents' => 500,
            'total_cents' => 8000,
            'name' => 'Casey Demo',
            'street' => '1 Test Street',
            'postal_code' => '00000',
            'city' => 'Testville',
            'country' => 'Testland',
            'phone' => '+1 555 0100',
            'expires_at' => '2030-01-01 12:30:00.000',
            'paid_at' => null,
        ], self::row('SELECT status, provider, delivery_cents, total_cents, name, street, postal_code, city, country,'
            . ' phone, expires_at, paid_at FROM orders'));
        self::assertSame(['Coaster', 'Plaque'], self::column('SELECT item_name FROM order_lines ORDER BY id'));
        self::assertSame(['Happy 30', 'Room 4'], self::column('SELECT text FROM order_lines ORDER BY id'));
        self::assertSame([1200, 3900], self::column('SELECT price_cents FROM order_lines ORDER BY id'));
        self::assertSame([['Happy 30', 3], ['Room 4', 1]], $this->cart());
    }

    public function testCheckoutChargesTodaysPrice(): void
    {
        $this->addLine();
        self::db()->exec("UPDATE catalog_items SET price_cents = 1300 WHERE name = 'Coaster'");

        $this->session();

        self::assertSame(1800, self::number('SELECT total_cents FROM orders'));
    }

    public function testAPriceInTheBodyIsRefused(): void
    {
        $this->addLine();

        self::assertSame(400, $this->checkOut(['total_cents' => 1])->status);
        self::assertSame(0, self::rowCount('orders'));
    }

    public function testAnEmptyCartMakesNoOrder(): void
    {
        $answer = $this->checkOut();

        self::assertSame([400, 'Your cart is empty.'], [$answer->status, $answer->json()['title']]);
        self::assertSame(0, self::rowCount('orders'));
    }

    public function testASecondCheckoutExpiresTheFirst(): void
    {
        $this->addLine();
        $first = $this->session();
        $second = $this->session();

        self::assertSame(['expired', 'pending'], self::statuses());
        self::assertSame(409, $this->asAccount('POST', "/api/payments/mock/{$first}/pay", $this->token)->status);
        self::assertSame(200, $this->asAccount('POST', "/api/payments/mock/{$second}/pay", $this->token)->status);
        self::assertSame(['expired', 'paid'], self::statuses());
    }

    public function testAnotherAccountsPendingOrderStays(): void
    {
        $this->addLine();
        $this->session();
        $this->token = $this->tokenFor('customer');
        $this->addLine();
        $this->session();

        self::assertSame(['pending', 'pending'], self::statuses());
    }

    public function testAnAccountGets20CheckoutsAnHour(): void
    {
        $this->addLine();

        for ($i = 1; $i <= 20; $i++) {
            self::assertSame(201, $this->checkOut()->status);
        }

        // A wrong address isn't a try.
        self::assertSame(400, $this->checkOut(['phone' => 'none'])->status);
        $this->clock->advance(60);
        $answer = $this->checkOut();
        self::assertSame([429, '3540'], [$answer->status, $answer->header('Retry-After')]);
        self::assertSame(20, self::rowCount('orders'));
    }

    public function testAnEmptyCartIsATryToo(): void
    {
        for ($i = 1; $i <= 20; $i++) {
            self::assertSame(400, $this->checkOut()->status);
        }

        self::assertSame(429, $this->checkOut()->status);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function closedRoutes(): iterable
    {
        yield 'checkout' => ['POST', '/api/checkout'];
        yield 'read' => ['GET', '/api/payments/mock/' . self::COASTER];
        yield 'pay' => ['POST', '/api/payments/mock/' . self::COASTER . '/pay'];
        yield 'decline' => ['POST', '/api/payments/mock/' . self::COASTER . '/decline'];
    }

    #[DataProvider('closedRoutes')]
    public function testEachRouteNeedsASignInAndTheShopsOrigin(string $method, string $path): void
    {
        self::assertSame(401, $this->send($method, $path, ['Content-Type' => 'application/json'], '{}')->status);

        if ($method === 'POST') {
            $answer = $this->asAccount($method, $path, $this->token, [], ['Origin' => 'https://other.test']);
            self::assertSame(
                [403, "This request didn't come from the shop."],
                [$answer->status, $answer->json()['title']],
            );
        }
    }
}
