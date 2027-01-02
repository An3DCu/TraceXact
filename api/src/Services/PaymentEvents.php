<?php

declare(strict_types=1);

namespace TraceXact\Services;

use TraceXact\Data\Carts;
use TraceXact\Data\Connection;
use TraceXact\Data\Deadlocks;
use TraceXact\Data\HandledEvents;
use TraceXact\Data\Orders;
use TraceXact\Http\AfterAnswer;
use TraceXact\Ids\UuidV7;
use TraceXact\Payments\BadSignature;
use TraceXact\Payments\PaymentEvent;
use TraceXact\Payments\PaymentProvider;
use TraceXact\Time\Clock;

/**
 * This class handles a provider's signed events. The webhook route and the mock's own buttons both
 * end here.
 */
final readonly class PaymentEvents
{
    public function __construct(
        private Connection $db,
        private Carts $carts,
        private Orders $orders,
        private HandledEvents $handled,
        private PaymentProvider $provider,
        private Clock $clock,
        private AfterAnswer $afterAnswer,
        private OrderMails $mails,
    ) {}

    /**
     * An event about an unknown session changes nothing. The same goes for a repeat.
     *
     * @throws BadSignature
     */
    public function handle(string $body, string $signature): void
    {
        $event = $this->provider->event($body, $signature);

        if ($event === null) {
            return;
        }

        $paid = Deadlocks::retry(fn(): ?string => $this->db->transaction(fn(): ?string => $this->settle($event)));

        if ($paid !== null) {
            $this->afterAnswer->add(fn() => $this->mails->send($paid, null));
        }
    }

    /**
     * @return ?string It's the id of an order that got paid by this event. Anything else gives null.
     */
    private function settle(PaymentEvent $event): ?string
    {
        $owner = $this->orders->ownerOf($this->provider->name(), $event->sessionId);

        if ($owner === null) {
            return null;
        }

        // Checkout locks the cart first too. The two then wait for each other in one order.
        $cartId = $this->carts->lock($owner);
        $order = $this->orders->lockBySession($this->provider->name(), $event->sessionId);

        if ($order === null || !$this->handled->add($this->provider->name(), $event->id)) {
            return null;
        }

        $next = $order->status->after($event->status);

        if ($next === $order->status) {
            return null;
        }

        if ($event->amountCents !== $order->totalCents || $event->currency !== 'eur') {
            error_log('An event for order ' . UuidV7::toText($order->id) . ' has the wrong amount or currency.');

            return null;
        }

        $now = $this->clock->now();

        if ($next === OrderStatus::Failed) {
            $this->orders->setFailed($order->id, $now);

            return null;
        }

        if ($next === OrderStatus::Expired) {
            $this->orders->expire($order->id, EndedBy::Time, $now);

            return null;
        }

        $this->orders->setPaid($order->id, $now);

        foreach ($order->lines as $line) {
            $this->carts->takeOut($cartId, $line['item_id'], $line['text'], $line['quantity']);
        }

        return $order->id;
    }
}
