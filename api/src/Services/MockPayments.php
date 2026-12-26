<?php

declare(strict_types=1);

namespace TraceXact\Services;

use TraceXact\Data\Orders;
use TraceXact\Payments\BadSignature;
use TraceXact\Payments\MockProvider;
use TraceXact\Time\Clock;

/**
 * This class runs the buttons on the mock provider's page. A button sends a signed event to the
 * same handler the webhook uses.
 */
final readonly class MockPayments
{
    public function __construct(
        private MockProvider $mock,
        private Orders $orders,
        private PaymentEvents $events,
        private Clock $clock,
    ) {}

    /**
     * This method reads the account's order behind a session. A session that has run out turns its
     * order expired first.
     *
     * @param string $userId It holds 16 bytes.
     * @return ?Order Null means the account has no such session.
     */
    public function find(string $userId, string $sessionId): ?Order
    {
        $this->orders->expireRunOut($userId, $this->clock->now());

        return $this->orders->findBySession($userId, $this->mock->name(), $sessionId);
    }

    /**
     * A second click gets the same answer. The order is settled once.
     *
     * @param string $userId It holds 16 bytes.
     * @return ?OrderStatus It's the order's status now. Null means the account has no such session.
     *
     * @throws BadSignature
     * @throws PaymentOver
     */
    public function send(string $userId, string $sessionId, OrderStatus $status): ?OrderStatus
    {
        $order = $this->find($userId, $sessionId);

        if ($order?->status === OrderStatus::Pending) {
            [$body, $signature] = $this->mock->signedEvent($sessionId, $status, $order->totalCents);
            $this->events->handle($body, $signature);
            $order = $this->find($userId, $sessionId);
        }

        if ($order === null || $order->status === $status || $order->status === OrderStatus::Paid) {
            return $order?->status;
        }

        throw new PaymentOver('The payment was declined or ran out.');
    }
}
