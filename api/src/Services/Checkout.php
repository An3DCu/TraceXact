<?php

declare(strict_types=1);

namespace TraceXact\Services;

use DateInterval;
use TraceXact\Data\Carts;
use TraceXact\Data\Connection;
use TraceXact\Data\Deadlocks;
use TraceXact\Data\Orders;
use TraceXact\Ids\UuidV7;
use TraceXact\Payments\PaymentPage;
use TraceXact\Payments\PaymentPageClosed;
use TraceXact\Payments\PaymentProvider;
use TraceXact\Time\Clock;

/**
 * This class turns a cart into a pending order and opens its payment page.
 *
 * An account has one pending order at most. The provider is never asked while a transaction is
 * open.
 */
final readonly class Checkout
{
    public function __construct(
        private Connection $db,
        private Cart $cart,
        private Carts $carts,
        private Orders $orders,
        private PaymentProvider $provider,
        private Clock $clock,
    ) {}

    /**
     * The cart stays as it is. The ordered lines leave it when the order is paid.
     *
     * @param string $userId It holds 16 bytes.
     * @return array{Order, PaymentPage}
     *
     * @throws EmptyCart
     * @throws PaymentPageClosed
     * @throws PaymentOver The account started another checkout in the meantime.
     */
    public function start(string $userId, Address $address): array
    {
        // An order that ran out keeps its own reason. Only an open one gets replaced.
        $this->orders->expireRunOut($userId, $this->clock->now());
        [$order, $oldSessions] = Deadlocks::retry(fn(): array => $this->db->transaction(
            fn(): array => $this->place($userId, $address),
        ));

        foreach ($oldSessions as $session) {
            $this->provider->close($session);
        }

        try {
            $page = $this->provider->open($order);
        } catch (PaymentPageClosed $e) {
            Deadlocks::retry(fn(): bool => $this->db->transaction(
                fn(): bool => $this->orders->expire($order->id, EndedBy::NoPage, $this->clock->now()),
            ));

            throw $e;
        }

        if (!$this->orders->setSession($order->id, $page->sessionId)) {
            $this->provider->close($page->sessionId);

            throw new PaymentOver('Another checkout took this one\'s place.');
        }

        return [$order, $page];
    }

    /**
     * @param string $userId It holds 16 bytes.
     * @return array{Order, list<string>} It holds the new order and the sessions to close.
     */
    private function place(string $userId, Address $address): array
    {
        $this->carts->lock($userId);
        $cart = $this->cart->read($userId);

        if ($cart['lines'] === []) {
            throw new EmptyCart('The cart has no line.');
        }

        $now = $this->clock->now();
        $order = new Order(
            UuidV7::generate(),
            $userId,
            OrderStatus::Pending,
            array_map(static fn(array $line): array => [
                'item_id' => UuidV7::fromText($line['item']['id']),
                'name' => $line['item']['name'],
                'text' => $line['text'],
                'quantity' => $line['quantity'],
                'price_cents' => $line['item']['price_cents'],
            ], $cart['lines']),
            $cart['delivery_cents'],
            $cart['total_cents'],
            $now,
            $now->add(new DateInterval("PT{$this->provider->lifetime()}S")),
            $this->provider->name(),
        );
        $oldSessions = $this->orders->expirePending($userId, $this->provider->name(), $now);
        $this->orders->insert($order, $address);

        return [$order, $oldSessions];
    }
}
