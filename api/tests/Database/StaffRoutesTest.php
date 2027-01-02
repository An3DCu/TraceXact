<?php

declare(strict_types=1);

namespace TraceXact\Tests\Database;

use PHPUnit\Framework\Attributes\DataProvider;
use TraceXact\Ids\UuidV7;
use TraceXact\Tests\Support\Answer;
use TraceXact\Tests\Support\Http;
use TraceXact\Tests\Unit\AddressRulesTest;

final class StaffRoutesTest extends PaymentTestCase
{
    private string $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->staff = $this->tokenFor('staff');
        self::db()->exec("UPDATE users SET name = 'Sam Demo' WHERE role = 'staff'");
    }

    public function testEveryStaffRouteInTheSpecRefusesAVisitorAndACustomer(): void
    {
        $routes = self::staffRoutes();
        self::assertContains(['POST', '/api/staff/orders/{id}/step'], $routes);
        self::assertGreaterThanOrEqual(3, count($routes));

        foreach ($routes as [$method, $path]) {
            $path = str_replace('{id}', self::COASTER, $path);
            $json = ['Content-Type' => 'application/json', 'Origin' => Http::ORIGIN];
            self::assertSame(401, $this->send($method, $path, $json, '{}')->status, $path);

            $answer = $this->asAccount($method, $path, $this->token, $method === 'GET' ? null : []);
            self::assertSame(
                [403, "Your account can't do that."],
                [$answer->status, $answer->json()['title']],
                $path,
            );
        }
    }

    public function testEveryStaffWriteNeedsTheShopsOrigin(): void
    {
        $writes = array_filter(self::staffRoutes(), static fn(array $route): bool => $route[0] !== 'GET');
        self::assertNotEmpty($writes);

        foreach ($writes as [$method, $path]) {
            $answer = $this->asAccount(
                $method,
                str_replace('{id}', self::COASTER, $path),
                $this->staff,
                [],
                ['Origin' => 'https://other.example'],
            );
            self::assertSame(
                [403, "This request didn't come from the shop."],
                [$answer->status, $answer->json()['title']],
            );
        }
    }

    public function testToDoHoldsPaidOrdersWithTheOldestPaymentFirst(): void
    {
        $first = $this->order('pay');
        $this->clock->advance(60);
        $second = $this->order('pay');
        $this->clock->advance(60);
        // The first order is older. Its payment came last.
        self::db()->prepare("UPDATE orders SET paid_at = '2030-01-01 12:02:00' WHERE session_id = ?")
            ->execute([$first]);
        $declined = $this->order('decline');
        $arrived = $this->order('pay');
        self::db()->prepare("UPDATE orders SET step = 'delivered' WHERE session_id = ?")->execute([$arrived]);
        $waiting = $this->order();

        $answer = $this->list('');

        self::assertSame([$second, $first], self::sessions($answer));
        self::assertFalse($answer->json()['more']);
        self::assertSame(
            [$waiting, $arrived, $declined, $second, $first],
            self::sessions($this->list('?show=all')),
        );
    }

    public function testARowHoldsTheAccountsNameAndNoAddress(): void
    {
        $this->order('pay');
        // The parcel goes to someone else.
        self::db()->exec("UPDATE orders SET name = 'Robin Demo'");

        $answer = $this->list('');
        $items = $answer->json()['items'];

        self::assertIsArray($items);
        self::assertIsArray($items[0]);
        unset($items[0]['id']);
        self::assertSame([
            'customer' => 'Casey Demo',
            'status' => 'paid',
            'step' => null,
            'ended_by' => null,
            'created_at' => '2030-01-01T12:00:00+00:00',
            'total_cents' => 1700,
        ], $items[0]);
        self::assertStringNotContainsString('Test Street', $answer->body);
    }

    public function testAListGoesOnBehindItsLastOrder(): void
    {
        $this->order('pay');
        // Every copy shares one moment. Only the id tells them apart.
        self::db()->exec(
            'INSERT INTO orders (id, user_id, status, provider, delivery_cents, total_cents, name, street,'
            . ' postal_code, city, country, phone, created_at, expires_at, paid_at)'
            . ' SELECT UUID_TO_BIN(UUID()), user_id, status, provider, delivery_cents, total_cents, name, street,'
            . ' postal_code, city, country, phone, created_at, expires_at, paid_at'
            . ' FROM orders JOIN (SELECT 1 FROM information_schema.columns LIMIT 51) AS copies',
        );
        foreach (['to_do', 'all'] as $show) {
            $first = self::ids($this->list("?show={$show}"));
            self::assertCount(50, $first);
            self::assertTrue($this->list("?show={$show}")->json()['more']);

            $rest = $this->list("?show={$show}&after={$first[49]}");

            self::assertCount(2, self::ids($rest));
            self::assertFalse($rest->json()['more']);
            self::assertCount(52, array_unique([...$first, ...self::ids($rest)]));
        }
    }

    public function testAWrongQueryIsNamed(): void
    {
        $answer = $this->list('?show=mine&after=one');

        self::assertSame(400, $answer->status);
        self::assertSame([
            ['field' => 'show', 'code' => 'invalid', 'detail' => 'Use to_do or all.'],
            ['field' => 'after', 'code' => 'invalid', 'detail' => "Send an order's id."],
        ], $answer->json()['problems']);
    }

    public function testAnOrderMovesThroughItsThreeSteps(): void
    {
        $id = $this->paidOrder();

        foreach (['making' => 'sent', 'sent' => 'delivered', 'delivered' => null] as $step => $next) {
            $this->clock->advance(60);
            $answer = $this->move($id, $step);
            self::assertSame(200, $answer->status);
            self::assertSame(
                ['paid', $step, $next],
                [$answer->json()['status'], $answer->json()['step'], $answer->json()['next_step']],
            );
        }

        $page = $this->asAccount('GET', "/api/staff/orders/{$id}", $this->staff)->json();
        self::assertSame([
            ['step' => 'ordered', 'at' => '2030-01-01T12:00:00+00:00', 'by' => 'Casey Demo'],
            ['step' => 'paid', 'at' => '2030-01-01T12:00:00+00:00', 'by' => null],
            ['step' => 'making', 'at' => '2030-01-01T12:01:00+00:00', 'by' => 'Sam Demo'],
            ['step' => 'sent', 'at' => '2030-01-01T12:02:00+00:00', 'by' => 'Sam Demo'],
            ['step' => 'delivered', 'at' => '2030-01-01T12:03:00+00:00', 'by' => 'Sam Demo'],
        ], $page['steps']);
        self::assertSame(AddressRulesTest::ADDRESS, $page['address']);
        self::assertSame('Casey Demo', $page['customer']);
        self::assertSame(
            [['name' => 'Coaster', 'text' => 'Happy 30', 'quantity' => 1, 'price_cents' => 1200]],
            $page['lines'],
        );
        self::assertSame([500, 1700], [$page['delivery_cents'], $page['total_cents']]);
        self::assertStringNotContainsString('@', json_encode($page, JSON_THROW_ON_ERROR));

        $own = $this->asAccount('GET', "/api/orders/{$id}", $this->token);
        self::assertSame('delivered', $own->json()['step']);
        self::assertStringNotContainsString('Sam Demo', $own->body);
    }

    public function testOnlyAPaidOrderHasANextStep(): void
    {
        $id = $this->paidOrder();

        foreach (["'pending'", "'failed'", "'expired'"] as $status) {
            self::db()->exec("UPDATE orders SET status = {$status}");
            $page = $this->asAccount('GET', "/api/staff/orders/{$id}", $this->staff)->json();

            self::assertNull($page['next_step']);
        }
    }

    public function testTheAdminMovesAnOrderToo(): void
    {
        $id = $this->paidOrder();

        self::assertSame(200, $this->asAccount(
            'POST',
            "/api/staff/orders/{$id}/step",
            $this->tokenFor('admin'),
            ['step' => 'making'],
        )->status);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function wrongMoves(): iterable
    {
        $right = [
            "'paid', step = NULL" => 'making',
            "'paid', step = 'making'" => 'sent',
            "'paid', step = 'sent'" => 'delivered',
        ];
        $states = [...array_keys($right), "'paid', step = 'delivered'", "'pending'", "'failed'", "'expired'"];

        foreach ($states as $state) {
            foreach (['making', 'sent', 'delivered'] as $step) {
                if (($right[$state] ?? null) !== $step) {
                    yield "{$state} to {$step}" => [$state, $step];
                }
            }
        }
    }

    #[DataProvider('wrongMoves')]
    public function testNoStepCanBeSkippedRepeatedOrTakenBack(string $state, string $step): void
    {
        $id = $this->paidOrder();
        self::db()->exec("UPDATE orders SET status = {$state}");
        $before = self::column('SELECT CONCAT(status, IFNULL(step, \'\')) FROM orders');

        $answer = $this->move($id, $step);

        self::assertSame(
            [409, 'This order is at another step now.'],
            [$answer->status, $answer->json()['title']],
        );
        self::assertSame($before, self::column('SELECT CONCAT(status, IFNULL(step, \'\')) FROM orders'));
        self::assertSame(2, self::rowCount('order_steps'));
    }

    public function testAnUnknownOrderAndAWrongBodyAreRefused(): void
    {
        foreach ([self::COASTER, 'one', '%C3%A9', '%FF', str_repeat('a', 300)] as $id) {
            self::assertSame(404, $this->asAccount('GET', "/api/staff/orders/{$id}", $this->staff)->status, $id);
            self::assertSame(404, $this->move($id, 'making')->status, $id);
        }

        $id = $this->paidOrder();
        $wrong = [
            [[], 'step', 'missing'],
            [['step' => 'paid'], 'step', 'invalid'],
            [['step' => 1], 'step', 'invalid'],
            [['step' => 'making', 'role' => 'admin'], 'role', 'unknown'],
        ];

        foreach ($wrong as [$fields, $field, $code]) {
            $answer = $this->asAccount('POST', "/api/staff/orders/{$id}/step", $this->staff, $fields);
            $problems = $answer->json()['problems'] ?? null;
            self::assertSame(400, $answer->status);
            self::assertIsArray($problems);
            self::assertCount(1, $problems);
            self::assertIsArray($problems[0]);
            self::assertSame([$field, $code], [$problems[0]['field'], $problems[0]['code']]);
        }

        self::assertSame([null], self::column('SELECT step FROM orders'));
    }

    public function testReadingEndsACustomersRunOutOrder(): void
    {
        $this->order();
        $this->clock->advance(1801);
        $staff = $this->tokenFor('staff');

        $items = $this->asAccount('GET', '/api/staff/orders?show=all', $staff)->json()['items'];

        self::assertIsArray($items);
        self::assertIsArray($items[0]);
        self::assertSame(['expired', 'time'], [$items[0]['status'], $items[0]['ended_by']]);
    }

    public function testReadsAndWritesHaveAWindowEach(): void
    {
        for ($i = 1; $i <= 60; $i++) {
            self::assertSame(404, $this->move('one', 'making')->status);
        }

        self::assertSame(429, $this->move('one', 'making')->status);

        for ($i = 1; $i <= 120; $i++) {
            self::assertSame(200, $this->list('')->status);
        }

        $answer = $this->list('');
        self::assertSame([429, '60'], [$answer->status, $answer->header('Retry-After')]);
        self::assertSame(200, $this->asAccount('GET', '/api/staff/orders', $this->tokenFor('admin'))->status);
    }

    /**
     * @return list<array{string, string}> It holds each staff route's method and path from the
     * spec. A route added later is in it too.
     */
    private static function staffRoutes(): array
    {
        $spec = file_get_contents(dirname(__DIR__, 3) . '/docs/openapi.yaml');
        self::assertIsString($spec);
        $routes = [];
        $path = '';

        foreach (explode("\n", $spec) as $line) {
            if (preg_match("#^  '?(/[^':]+)'?:$#", $line, $match) === 1) {
                $path = $match[1];
            } elseif (preg_match('/^    (get|post|put|patch|delete):$/', $line, $match) === 1) {
                if (str_starts_with($path, '/api/staff/')) {
                    $routes[] = [strtoupper($match[1]), $path];
                }
            }
        }

        return $routes;
    }

    /**
     * @return string It's the payment session's id.
     */
    private function order(?string $press = null): string
    {
        $this->addLine();
        $session = $this->session();

        if ($press !== null) {
            $this->press($session, $press);
        }

        return $session;
    }

    private function press(string $session, string $button): void
    {
        $path = "/api/payments/mock/{$session}/{$button}";
        self::assertSame(200, $this->asAccount('POST', $path, $this->token)->status);
    }

    private function paidOrder(): string
    {
        $this->order('pay');
        $id = self::column('SELECT id FROM orders')[0];
        self::assertIsString($id);

        return UuidV7::toText($id);
    }

    private function list(string $query): Answer
    {
        return $this->asAccount('GET', "/api/staff/orders{$query}", $this->staff);
    }

    private function move(string $id, string $step): Answer
    {
        return $this->asAccount('POST', "/api/staff/orders/{$id}/step", $this->staff, ['step' => $step]);
    }

    /**
     * @return list<string>
     */
    private static function ids(Answer $answer): array
    {
        $items = $answer->json()['items'] ?? null;
        self::assertIsArray($items);
        $ids = [];

        foreach ($items as $item) {
            self::assertIsArray($item);
            self::assertIsString($item['id']);
            $ids[] = $item['id'];
        }

        return $ids;
    }

    /**
     * @return list<mixed> It holds each listed order's payment session.
     */
    private static function sessions(Answer $answer): array
    {
        return array_map(static function (string $id): mixed {
            $statement = self::db()->prepare('SELECT session_id FROM orders WHERE id = ?');
            $statement->execute([UuidV7::fromText($id)]);

            return $statement->fetchColumn();
        }, self::ids($answer));
    }
}
