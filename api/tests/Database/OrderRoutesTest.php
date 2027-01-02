<?php

declare(strict_types=1);

namespace TraceXact\Tests\Database;

use PDO;
use TraceXact\Config\DatabaseSettings;
use TraceXact\Tests\Support\Answer;
use TraceXact\Tests\Support\FailingPdo;
use TraceXact\Tests\Support\FakeStripe;
use TraceXact\Tests\Support\Http;
use TraceXact\Tests\Unit\AddressRulesTest;

final class OrderRoutesTest extends PaymentTestCase
{
    public function testTheListHoldsTheNewestOrderFirst(): void
    {
        $this->addLine('Happy 30', 2);
        $first = $this->session();
        $this->press($first, 'pay');
        $this->clock->advance(60);
        $this->addLine('Room 4', 1, self::PLAQUE);
        $second = $this->session();

        $answer = $this->list();

        self::assertSame(200, $answer->status);
        self::assertSame([
            [
                'status' => 'pending',
                'step' => null,
                'ended_by' => null,
                'created_at' => '2030-01-01T12:01:00+00:00',
                'lines' => [['name' => 'Plaque', 'text' => 'Room 4', 'quantity' => 1, 'price_cents' => 3900]],
                'delivery_cents' => 500,
                'total_cents' => 4400,
                'payment_url' => "http://localhost:8080/pay/{$second}",
            ],
            [
                'status' => 'paid',
                'step' => null,
                'ended_by' => null,
                'created_at' => '2030-01-01T12:00:00+00:00',
                'lines' => [['name' => 'Coaster', 'text' => 'Happy 30', 'quantity' => 2, 'price_cents' => 1200]],
                'delivery_cents' => 500,
                'total_cents' => 2900,
                'payment_url' => null,
            ],
        ], self::withoutIds($answer));
    }

    public function testEachOrderKeepsItsOwnLinesInTheirOrder(): void
    {
        $this->addLine('One');
        $this->addLine('Two');
        $this->session();
        $this->clock->advance(1);
        $this->addLine('Three');
        $this->session();

        self::assertSame(
            [['One', 'Two', 'Three'], ['One', 'Two']],
            array_map(static function (array $order): array {
                self::assertIsArray($order['lines']);

                return array_column($order['lines'], 'text');
            }, self::withoutIds($this->list())),
        );
    }

    public function testANewAccountHasNoOrders(): void
    {
        self::assertSame(['items' => []], $this->list()->json());
    }

    public function testTheListStopsAt50(): void
    {
        $this->addLine();
        $this->session();
        self::db()->exec(
            'INSERT INTO orders (id, user_id, status, provider, delivery_cents, total_cents, name, street,'
            . ' postal_code, city, country, phone, created_at, expires_at)'
            . " SELECT UUID_TO_BIN(UUID()), user_id, 'paid', provider, delivery_cents, total_cents, name, street,"
            . " postal_code, city, country, phone, '2029-01-01', expires_at"
            . ' FROM orders JOIN (SELECT 1 FROM information_schema.columns LIMIT 50) AS fifty',
        );
        self::assertSame(51, self::rowCount('orders'));

        $orders = self::withoutIds($this->list());

        self::assertCount(50, $orders);
        self::assertSame('pending', $orders[0]['status']);
    }

    public function testOneOrderComesWithItsAddress(): void
    {
        $this->addLine();
        $id = $this->checkOut()->json()['order_id'];
        self::assertIsString($id);

        $order = $this->asAccount('GET', "/api/orders/{$id}", $this->token)->json();
        $listed = $this->list()->json()['items'];

        self::assertIsArray($listed);
        self::assertSame(AddressRulesTest::ADDRESS, $order['address']);
        unset($order['address'], $order['steps']);
        self::assertSame($listed[0], $order);
        self::assertStringNotContainsString('Test Street', $this->list()->body);
    }

    public function testAnotherAccountsOrderGets404(): void
    {
        $this->addLine();
        $id = $this->checkOut()->json()['order_id'];
        self::assertIsString($id);

        foreach (['customer', 'staff', 'admin'] as $role) {
            $other = $this->tokenFor($role);
            self::assertSame(404, $this->asAccount('GET', "/api/orders/{$id}", $other)->status);
            self::assertSame(['items' => []], $this->asAccount('GET', '/api/orders', $other)->json());
        }
    }

    public function testAnUnknownOrMalformedIdGets404(): void
    {
        $malformed = ['one', '%C3%A9', '%F0%9F%98%80', '%FF', str_repeat('a', 300), strtoupper(self::COASTER)];

        foreach ([self::COASTER, ...$malformed] as $id) {
            self::assertSame(404, $this->asAccount('GET', "/api/orders/{$id}", $this->token)->status, $id);
        }
    }

    public function testBothRoutesExpireARunOutOrder(): void
    {
        $this->addLine();
        $this->session();
        $this->wait(1801);
        self::assertSame(['expired', null], $this->statusAndPage($this->list()));

        $id = $this->checkOut()->json()['order_id'];
        self::assertIsString($id);
        $this->wait(1801);
        $order = $this->asAccount('GET', "/api/orders/{$id}", $this->token)->json();
        self::assertSame(['expired', null], [$order['status'], $order['payment_url']]);
    }

    public function testAReadThatMeetsTwoDeadlocksRunsAgain(): void
    {
        $this->addLine();
        $this->session();
        $this->wait(1801);
        $pdo = new FailingPdo(DatabaseSettings::fromEnvironment(), "UPDATE orders SET status = 'expired'", 1213, 2);

        $answer = Http::send(
            'GET',
            '/api/orders',
            ['Authorization' => "Bearer {$this->token}"],
            connect: static fn(): PDO => $pdo,
            clock: $this->clock,
        );

        self::assertSame(200, $answer->status);
        self::assertSame(2, $pdo->refused);
        self::assertSame(['expired', null], $this->statusAndPage($answer));
    }

    public function testAPendingStripeOrderHasNoPaymentPage(): void
    {
        $this->stripe = new FakeStripe();
        $this->addLine();
        $this->session();

        // The mock can't open Stripe's session either.
        foreach ([$this->stripe, null] as $stripe) {
            $this->stripe = $stripe;
            self::assertSame(['pending', null], $this->statusAndPage($this->list()));
        }
    }

    public function testBothRoutesShare60ReadsAMinutePerAccount(): void
    {
        $other = $this->tokenFor('customer');

        for ($i = 1; $i <= 30; $i++) {
            self::assertSame(200, $this->list()->status);
            self::assertSame(404, $this->asAccount('GET', '/api/orders/one', $this->token)->status);
        }

        $answer = $this->list();
        self::assertSame(429, $answer->status);
        self::assertSame('60', $answer->header('Retry-After'));
        self::assertSame(429, $this->asAccount('GET', '/api/orders/one', $this->token)->status);
        self::assertSame(200, $this->asAccount('GET', '/api/orders', $other)->status);

        $this->wait(60);
        self::assertSame(200, $this->list()->status);
    }

    public function testBothRoutesNeedASignIn(): void
    {
        self::assertSame(401, $this->send('GET', '/api/orders')->status);
        self::assertSame(401, $this->send('GET', '/api/orders/' . self::COASTER)->status);
    }

    private function list(): Answer
    {
        return $this->asAccount('GET', '/api/orders', $this->token);
    }

    private function press(string $id, string $button): void
    {
        self::assertSame(200, $this->asAccount('POST', "/api/payments/mock/{$id}/{$button}", $this->token)->status);
    }

    /**
     * @return array{mixed, mixed}
     */
    private function statusAndPage(Answer $answer): array
    {
        $order = self::withoutIds($answer)[0];

        return [$order['status'], $order['payment_url']];
    }

    /**
     * @return list<array<mixed>>
     */
    private static function withoutIds(Answer $answer): array
    {
        $items = $answer->json()['items'] ?? null;
        self::assertIsArray($items);
        $orders = [];

        foreach ($items as $order) {
            self::assertIsArray($order);
            unset($order['id']);
            $orders[] = $order;
        }

        return $orders;
    }
}
