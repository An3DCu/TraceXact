<?php

declare(strict_types=1);

namespace TraceXact\Tests\Database;

use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use TraceXact\Config\DatabaseSettings;
use TraceXact\Ids\UuidV7;
use TraceXact\Tests\Support\Answer;
use TraceXact\Tests\Support\FailingPdo;
use TraceXact\Tests\Support\FakeStripe;
use TraceXact\Tests\Support\Http;

/**
 * A new status has to add a line to the order's timeline. These tests cover each one.
 */
final class OrderTimelineTest extends PaymentTestCase
{
    private const START = '2030-01-01T12:00:00+00:00';

    public function testAPaidOrderShowsItsStartAndItsPayment(): void
    {
        $this->addLine();
        $session = $this->session();
        $this->clock->advance(60);
        $this->asAccount('POST', "/api/payments/mock/{$session}/pay", $this->token);

        self::assertSame(
            [['ordered', self::START], ['paid', '2030-01-01T12:01:00+00:00']],
            $this->timeline(),
        );
        self::assertSame([['paid', null, null]], self::orders());
    }

    public function testADeclinedOrderSaysSo(): void
    {
        $this->addLine();
        $session = $this->session();
        $this->asAccount('POST', "/api/payments/mock/{$session}/decline", $this->token);

        self::assertSame([['ordered', self::START], ['declined', self::START]], $this->timeline());
        self::assertSame([['failed', null, null]], self::orders());
    }

    public function testARunOutOrderShowsWhenItsSessionEnded(): void
    {
        $this->addLine();
        $this->session();
        $this->wait(7200);

        // Nobody looked for two hours. The session ended after 30 minutes.
        self::assertSame(
            [['ordered', self::START], ['timed_out', '2030-01-01T12:30:00+00:00']],
            $this->timeline(),
        );
        self::assertSame([['expired', null, 'time']], self::orders());

        // A second read adds nothing.
        self::assertCount(2, $this->timeline());
    }

    public function testANewCheckoutDoesNotReplaceARunOutOrder(): void
    {
        $this->addLine();
        $this->session();
        $this->wait(7200);
        // Nobody read an order meanwhile.
        $this->session();

        self::assertSame([['expired', null, 'time'], ['pending', null, null]], self::orders());
        self::assertSame(
            [['ordered', self::START], ['timed_out', '2030-01-01T12:30:00+00:00']],
            $this->timeline(),
        );
    }

    public function testAReplacedOrderSaysSo(): void
    {
        $this->addLine();
        $this->session();
        $this->clock->advance(60);
        $this->session();

        self::assertSame(
            [['ordered', self::START], ['replaced', '2030-01-01T12:01:00+00:00']],
            $this->timeline(),
        );
        self::assertSame([['expired', null, 'newer_order'], ['pending', null, null]], self::orders());
    }

    public function testAnOrderWithoutAPaymentPageSaysSo(): void
    {
        $this->stripe = new FakeStripe();
        $this->stripe->isDown = true;
        $this->addLine();
        self::logged(fn(): Answer => $this->checkOut(), 503);

        self::assertSame([['ordered', self::START], ['no_page', self::START]], $this->timeline());
        self::assertSame([['expired', null, 'no_page']], self::orders());
    }

    public function testAnOrderPaidAfterItEndedLosesItsReason(): void
    {
        $this->stripe = new FakeStripe();
        $this->addLine();
        $this->session();
        $this->stripeEvent('checkout.session.expired', 'unpaid', 'evt_1');
        self::assertSame([['expired', null, 'time']], self::orders());

        $this->stripeEvent('checkout.session.completed', 'paid', 'evt_2');

        self::assertSame([['paid', null, null]], self::orders());
        self::assertSame(['ordered', 'timed_out', 'paid'], array_column($this->timeline(), 0));
    }

    public function testALatePaymentEventNeverPullsAStepBack(): void
    {
        $this->stripe = new FakeStripe();
        $this->addLine();
        $this->session();
        $this->stripeEvent('checkout.session.completed', 'paid', 'evt_1');
        self::db()->exec("UPDATE orders SET step = 'sent'");

        $this->stripeEvent('checkout.session.completed', 'paid', 'evt_2');
        $this->stripeEvent('checkout.session.expired', 'unpaid', 'evt_3');

        self::assertSame([['paid', 'sent', null]], self::orders());
        self::assertCount(2, $this->timeline());
    }

    public function testADeletedAccountTakesItsOrdersAndLeavesTheStepsItMade(): void
    {
        $this->addLine();
        $session = $this->session();
        $this->asAccount('POST', "/api/payments/mock/{$session}/pay", $this->token);
        $id = self::column('SELECT id FROM orders')[0];
        self::assertIsString($id);
        $staff = $this->tokenFor('staff');
        $path = '/api/staff/orders/' . UuidV7::toText($id);
        self::assertSame(200, $this->asAccount('POST', "{$path}/step", $staff, ['step' => 'making'])->status);

        self::db()->exec("DELETE FROM users WHERE role = 'staff'");
        self::assertSame(['ordered', 'paid', 'making'], array_column($this->timeline(), 0));
        self::assertSame(1, self::rowCount('order_steps WHERE person_id IS NOT NULL'));

        self::db()->exec("DELETE FROM users WHERE role = 'customer'");
        self::assertSame([0, 0], [self::rowCount('orders'), self::rowCount('order_steps')]);
    }

    public function testAnOrderNeverChangesWithoutItsLineInTheTimeline(): void
    {
        $this->addLine();
        $session = $this->session();
        $pay = "/api/payments/mock/{$session}/pay";

        self::assertSame(500, $this->withoutTimeline('POST', $pay, $this->token)->status);
        self::assertSame([['pending', null, null]], self::orders());
        self::assertSame([['Happy 30', 1]], $this->cart());

        self::assertSame(200, $this->asAccount('POST', $pay, $this->token)->status);
        $id = self::column('SELECT id FROM orders')[0];
        self::assertIsString($id);
        $move = '/api/staff/orders/' . UuidV7::toText($id) . '/step';

        self::assertSame(
            500,
            $this->withoutTimeline('POST', $move, $this->tokenFor('staff'), '{"step":"making"}')->status,
        );
        self::assertSame([['paid', null, null]], self::orders());

        $this->addLine('Room 4');
        $this->session();
        $this->wait(1801);

        self::assertSame(500, $this->withoutTimeline('GET', '/api/orders', $this->token)->status);
        self::assertSame([['paid', null, null], ['pending', null, null]], self::orders());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function brokenRows(): iterable
    {
        yield 'a step on an unpaid order' => ["UPDATE orders SET step = 'making'"];
        yield 'a reason on a pending order' => ["UPDATE orders SET ended_by = 'time'"];
    }

    #[DataProvider('brokenRows')]
    public function testTheTableRefusesAStepOrAReasonThatDoesNotFit(string $sql): void
    {
        $this->addLine();
        $this->session();

        $this->expectExceptionMessage('Check constraint');
        self::db()->exec($sql);
    }

    public function testTheMigrationGivesAnOlderOrderItsStartAndItsPayment(): void
    {
        $this->addLine();
        $session = $this->session();
        $this->clock->advance(60);
        $this->asAccount('POST', "/api/payments/mock/{$session}/pay", $this->token);
        $this->addLine('Room 4');
        $this->clock->advance(60);
        $declined = $this->session();
        $this->asAccount('POST', "/api/payments/mock/{$declined}/decline", $this->token);
        $db = self::db();
        $db->exec('DELETE FROM order_steps');

        foreach (self::statementsOf('0008_order_steps.sql') as $statement) {
            if (str_starts_with($statement, 'INSERT')) {
                $db->exec($statement);
            }
        }

        self::assertSame(
            [['ordered', self::START], ['paid', '2030-01-01T12:01:00+00:00']],
            $this->timeline(),
        );
        // The database had no time for the second one's decline.
        self::assertSame([['ordered', '2030-01-01T12:02:00+00:00']], $this->timeline(1));
    }

    /**
     * @return list<array{mixed, mixed}> It holds each line's step and time as the customer reads
     * them.
     */
    private function timeline(int $place = 0): array
    {
        $id = self::column('SELECT id FROM orders ORDER BY created_at, id')[$place];
        self::assertIsString($id);
        $order = $this->asAccount('GET', '/api/orders/' . UuidV7::toText($id), $this->token)->json();
        $steps = $order['steps'] ?? null;
        self::assertIsArray($steps);

        return array_values(array_map(static function (mixed $step): array {
            self::assertIsArray($step);
            self::assertSame(['step', 'at'], array_keys($step));

            return [$step['step'], $step['at']];
        }, $steps));
    }

    /**
     * @return list<array<mixed>> It holds each order's status, step and reason.
     */
    private static function orders(): array
    {
        $result = self::db()->query('SELECT status, step, ended_by FROM orders ORDER BY created_at, id');
        self::assertNotFalse($result);

        return array_values($result->fetchAll(PDO::FETCH_NUM));
    }

    /**
     * This method sends a request while the database refuses every new line of a timeline.
     */
    private function withoutTimeline(string $method, string $path, string $token, string $body = ''): Answer
    {
        $pdo = new FailingPdo(DatabaseSettings::fromEnvironment(), 'INSERT INTO order_steps', 1146, 99);
        $answer = null;
        self::logged(function () use ($method, $path, $token, $body, $pdo, &$answer): Answer {
            return $answer = Http::send(
                $method,
                $path,
                ['Content-Type' => 'application/json', 'Origin' => Http::ORIGIN, 'Authorization' => "Bearer {$token}"],
                $body,
                static fn(): PDO => $pdo,
                clock: $this->clock,
            );
        }, 500);
        self::assertInstanceOf(Answer::class, $answer);

        return $answer;
    }

    private function stripeEvent(string $type, string $payment, string $id): void
    {
        $body = FakeStripe::event($type, [
            'id' => 'cs_test_1',
            'payment_status' => $payment,
            'amount_total' => 1700,
        ], $id);
        self::assertSame(204, $this->send(
            'POST',
            '/api/payments/webhook',
            ['Stripe-Signature' => FakeStripe::sign($body)],
            $body,
        )->status);
    }
}
