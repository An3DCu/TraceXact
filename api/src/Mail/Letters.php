<?php

declare(strict_types=1);

namespace TraceXact\Mail;

use SensitiveParameter;
use TraceXact\Ids\UuidV7;
use TraceXact\Services\Order;
use TraceXact\Services\OrderStep;

/**
 * This class writes the shop's mails. No mail holds an account's name or an engraved text. Anyone can
 * register any email. A stranger's words would reach that person.
 */
final readonly class Letters
{
    /**
     * @param string $origin It's the shop's own address without a path.
     */
    public function __construct(
        private string $origin,
    ) {}

    public function paid(#[SensitiveParameter] string $to, Order $order): Message
    {
        $lines = [];

        foreach ($order->lines as $line) {
            $price = self::price($line['price_cents'] * $line['quantity']);
            $lines[] = "{$line['quantity']} x {$line['name']}   {$price}";
        }

        $lines[] = 'Delivery   ' . self::price($order->deliveryCents);
        $lines[] = 'Total   ' . self::price($order->totalCents);

        return $this->letter(
            $to,
            'Your order is paid',
            'Thanks for your order. Your payment arrived.',
            implode("\n", $lines),
            $this->link($order->id),
        );
    }

    public function step(#[SensitiveParameter] string $to, Order $order, OrderStep $step): Message
    {
        [$subject, $text] = match ($step) {
            OrderStep::Making => ['Your order is being made', 'We started making your order.'],
            OrderStep::Sent => [
                'Your order is on its way',
                'Your order left the workshop. It goes to the address you gave us.',
            ],
            OrderStep::Delivered => [
                'Your order is delivered',
                'Your order has arrived. Thanks for buying from us.',
            ],
        };

        return $this->letter($to, $subject, $text, $this->link($order->id));
    }

    /**
     * The token stands behind the #. A browser keeps that part to itself. No server's log gets it.
     */
    public function newPassword(#[SensitiveParameter] string $to, #[SensitiveParameter] string $token): Message
    {
        return $this->letter(
            $to,
            'Set a new password',
            'Set your new password here. The link works once for 60 minutes.',
            "{$this->origin}/reset-password#{$token}",
            "Someone asked for this link at TraceXact. Ignore this mail if that wasn't you."
                . ' Your password stays as it is.',
        );
    }

    private function link(string $orderId): string
    {
        return "Your order is at\n{$this->origin}/orders/" . UuidV7::toText($orderId);
    }

    private function letter(
        #[SensitiveParameter]
        string $to,
        string $subject,
        #[SensitiveParameter]
        string ...$parts,
    ): Message {
        return new Message($to, $subject, implode("\n\n", [
            'Hello,',
            ...$parts,
            "TraceXact\n{$this->origin}",
            'TraceXact is a made-up shop for a portfolio project. Its checkout takes no money.',
        ]) . "\n");
    }

    /**
     * 100000 cents read "1,000.00 EUR" like on the shop's pages.
     */
    private static function price(int $cents): string
    {
        return sprintf('%s.%02d EUR', number_format(intdiv($cents, 100)), $cents % 100);
    }
}
