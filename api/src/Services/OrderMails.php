<?php

declare(strict_types=1);

namespace TraceXact\Services;

use TraceXact\Data\Orders;
use TraceXact\Data\Users;
use Throwable;
use TraceXact\Ids\UuidV7;
use TraceXact\Mail\Letters;
use TraceXact\Mail\Mailer;
use TraceXact\Mail\MailFailed;

/**
 * This class mails a customer about an order. A failed mail leaves a line in the log. Nobody sends it
 * again.
 */
final readonly class OrderMails
{
    public function __construct(
        private Orders $orders,
        private Users $users,
        private Mailer $mailer,
        private Letters $letters,
    ) {}

    /**
     * @param string $orderId It holds 16 bytes.
     * @param ?OrderStep $step Null stands for the payment.
     */
    public function send(string $orderId, ?OrderStep $step): void
    {
        try {
            $this->mail($orderId, $step);
        } catch (Throwable $e) {
            $reason = $e instanceof MailFailed ? ' ' . $e->getMessage() : '';
            error_log('The mail for order ' . UuidV7::toText($orderId) . " failed.{$reason}");

            if (!$e instanceof MailFailed) {
                throw $e;
            }
        }
    }

    /**
     * @throws MailFailed
     */
    private function mail(string $orderId, ?OrderStep $step): void
    {
        $order = $this->orders->ofAnyone($orderId);
        $customer = $order === null ? null : $this->users->find($order->userId);

        // The account can be gone by now. Its orders go with it.
        if ($order === null || $customer === null) {
            return;
        }

        $this->mailer->send($step === null
            ? $this->letters->paid($customer->email, $order)
            : $this->letters->step($customer->email, $order, $step));
    }
}
