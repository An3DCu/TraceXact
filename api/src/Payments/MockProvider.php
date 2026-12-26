<?php

declare(strict_types=1);

namespace TraceXact\Payments;

use JsonException;
use TraceXact\Config\PaymentSettings;
use TraceXact\Data\MockSessions;
use TraceXact\Ids\UuidV7;
use TraceXact\Services\Order;
use TraceXact\Services\OrderStatus;

/**
 * This class stands in for a payment provider. Its page is the app's own /pay page. No money moves.
 *
 * Its events are signed. The webhook's handler checks them.
 */
final readonly class MockProvider implements PaymentProvider
{
    private const TYPES = ['payment.paid' => OrderStatus::Paid, 'payment.failed' => OrderStatus::Failed];

    public function __construct(
        private MockSessions $sessions,
        private MockSignature $signature,
        private string $appOrigin,
    ) {}

    public function name(): string
    {
        return PaymentSettings::MOCK;
    }

    public function lifetime(): int
    {
        return 30 * 60;
    }

    public function signatureHeader(): string
    {
        return 'Mock-Signature';
    }

    public function open(Order $order): PaymentPage
    {
        $id = UuidV7::generate();
        $this->sessions->insert($id, $order->id, $order->expiresAt);
        $text = UuidV7::toText($id);

        return new PaymentPage($text, $this->pageOf($text));
    }

    public function pageOf(string $sessionId): string
    {
        return "{$this->appOrigin}/pay/{$sessionId}";
    }

    /**
     * A mock session ends with its order. The order's status is checked before every payment.
     */
    public function close(string $sessionId): void {}

    /**
     * This method builds the signed event for a session. A session has one event of each kind. Its
     * id is the same every time.
     *
     * @return array{string, string} It holds the body and the signature.
     */
    public function signedEvent(string $sessionId, OrderStatus $status, int $amountCents): array
    {
        $body = json_encode([
            'id' => "{$sessionId}.{$status->value}",
            'type' => array_search($status, self::TYPES, true),
            'session_id' => $sessionId,
            'amount_cents' => $amountCents,
            'currency' => 'eur',
        ], JSON_THROW_ON_ERROR);

        return [$body, $this->signature->sign($body)];
    }

    public function event(string $body, string $signature): ?PaymentEvent
    {
        $this->signature->check($body, $signature);

        try {
            $event = json_decode($body, true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (!is_array($event)) {
            return null;
        }

        $type = $event['type'] ?? null;
        $status = is_string($type) ? self::TYPES[$type] ?? null : null;
        [$id, $sessionId] = [$event['id'] ?? null, $event['session_id'] ?? null];
        [$amount, $currency] = [$event['amount_cents'] ?? null, $event['currency'] ?? null];

        if (
            $status === null || !is_string($id) || !is_string($sessionId)
            || !is_int($amount) || !is_string($currency)
        ) {
            return null;
        }

        return new PaymentEvent($id, $sessionId, $status, $amount, $currency);
    }
}
