<?php

declare(strict_types=1);

namespace TraceXact\Payments;

use TraceXact\Services\Order;

/**
 * This interface takes a payment for an order. PAYMENT_PROVIDER picks the class behind it.
 */
interface PaymentProvider
{
    /**
     * This method gives the name PAYMENT_PROVIDER and the orders table use.
     */
    public function name(): string;

    /**
     * This method gives the number of seconds a session takes a payment.
     */
    public function lifetime(): int;

    /**
     * This method gives the name of the header that carries an event's signature.
     */
    public function signatureHeader(): string;

    /**
     * This method opens a session with the order's lines, its fee and its total.
     *
     * @throws PaymentPageClosed
     */
    public function open(Order $order): PaymentPage;

    /**
     * This method gives the address of an open session's page. Null means the shop doesn't have it.
     */
    public function pageOf(string $sessionId): ?string;

    /**
     * This method ends a session early. Nobody can pay it after that. A session that has ended
     * already stays as it is.
     */
    public function close(string $sessionId): void;

    /**
     * This method checks an event's signature and reads it. Null means the shop has no use for the
     * event.
     *
     * @throws BadSignature
     */
    public function event(string $body, string $signature): ?PaymentEvent;
}
