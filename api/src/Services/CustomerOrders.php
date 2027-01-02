<?php

declare(strict_types=1);

namespace TraceXact\Services;

use DateTimeImmutable;
use TraceXact\Data\Orders;
use TraceXact\Data\OrderSteps;
use TraceXact\Payments\PaymentProvider;
use TraceXact\Time\Clock;

/**
 * This class reads an account's own orders. A mock session that has run out turns its order expired
 * first.
 */
final readonly class CustomerOrders
{
    public const MOST = 50;

    public function __construct(
        private Orders $orders,
        private OrderSteps $steps,
        private PaymentProvider $provider,
        private Clock $clock,
    ) {}

    /**
     * @param string $userId It holds 16 bytes.
     * @return list<Order> The newest comes first.
     */
    public function newest(string $userId): array
    {
        $this->orders->expireRunOut($userId, $this->clock->now());

        return $this->orders->newest($userId, self::MOST);
    }

    /**
     * @param string $userId It holds 16 bytes.
     * @param string $id It holds 16 bytes.
     * @return ?array{Order, Address, list<array{step: TimelineStep, at: DateTimeImmutable, by: ?string}>} Null
     * means the account has no such order.
     */
    public function find(string $userId, string $id): ?array
    {
        $this->orders->expireRunOut($userId, $this->clock->now());
        $order = $this->orders->find($userId, $id);
        $address = $this->orders->address($userId, $id);

        return $order === null || $address === null ? null : [$order, $address, $this->steps->of($id)];
    }

    /**
     * This method gives the address where a pending order can still be paid.
     */
    public function paymentPage(Order $order): ?string
    {
        $isOpen = $order->status === OrderStatus::Pending && $order->provider === $this->provider->name();

        return $isOpen && $order->sessionId !== null ? $this->provider->pageOf($order->sessionId) : null;
    }
}
