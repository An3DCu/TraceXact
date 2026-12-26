<?php

declare(strict_types=1);

namespace TraceXact\Payments;

use Stripe\ApiRequestor;
use Stripe\Checkout\Session;
use Stripe\Event;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\SignatureVerificationException;
use Stripe\HttpClient\ClientInterface;
use Stripe\HttpClient\CurlClient;
use Stripe\Stripe;
use Stripe\StripeClient;
use Stripe\Webhook;
use TraceXact\Config\PaymentSettings;
use TraceXact\Ids\UuidV7;
use TraceXact\Services\Order;
use TraceXact\Services\OrderStatus;
use UnexpectedValueException;

/**
 * This class takes payments on Stripe's hosted page. PaymentSettings lets only a sandbox's keys in.
 *
 * Stripe gets the order's lines, its fee and its id. It never gets the customer's name, email,
 * address or phone from here.
 */
final readonly class StripeProvider implements PaymentProvider
{
    private const CONNECT_SECONDS = 5;
    private const ANSWER_SECONDS = 15;

    private StripeClient $stripe;

    /**
     * @param ?ClientInterface $http It sends the requests. Tests pass their own.
     */
    public function __construct(
        private PaymentSettings $settings,
        private string $appOrigin,
        ?ClientInterface $http = null,
    ) {
        if ($http === null) {
            $http = new CurlClient();
            $http->setConnectTimeout(self::CONNECT_SECONDS);
            $http->setTimeout(self::ANSWER_SECONDS);
        }

        ApiRequestor::setHttpClient($http);
        Stripe::setEnableTelemetry(false);
        $this->stripe = new StripeClient($settings->stripeKey);
    }

    public function name(): string
    {
        return PaymentSettings::STRIPE;
    }

    /**
     * Stripe refuses a session that ends in under 30 minutes by its own clock. One minute more
     * covers the way there.
     */
    public function lifetime(): int
    {
        return 31 * 60;
    }

    public function signatureHeader(): string
    {
        return 'Stripe-Signature';
    }

    public function open(Order $order): PaymentPage
    {
        $orderId = UuidV7::toText($order->id);
        $lines = array_map(
            static fn(array $line): array => self::line(
                $line['quantity'],
                $line['price_cents'],
                ['name' => $line['name'], 'description' => $line['text']],
            ),
            $order->lines,
        );

        try {
            $session = $this->stripe->checkout->sessions->create([
                'mode' => 'payment',
                'client_reference_id' => $orderId,
                'line_items' => [...$lines, self::line(1, $order->deliveryCents, ['name' => 'Delivery'])],
                'success_url' => "{$this->appOrigin}/thanks",
                'cancel_url' => "{$this->appOrigin}/cart",
                'expires_at' => $order->expiresAt->getTimestamp(),
            ], ['idempotency_key' => $orderId]);
        } catch (ApiErrorException $e) {
            self::log('opened no session', $e);

            throw new PaymentPageClosed('Stripe opened no session.');
        }

        if (!is_string($session->url)) {
            throw new PaymentPageClosed('Stripe sent a session without an address.');
        }

        return new PaymentPage($session->id, $session->url);
    }

    /**
     * The shop doesn't store the address of Stripe's page.
     */
    public function pageOf(string $sessionId): ?string
    {
        return null;
    }

    public function close(string $sessionId): void
    {
        try {
            $this->stripe->checkout->sessions->expire($sessionId);
        } catch (ApiErrorException $e) {
            // The session may be paid or over already. Its own event then settles the order.
            self::log('closed no session', $e);
        }
    }

    public function event(string $body, string $signature): ?PaymentEvent
    {
        try {
            $event = Webhook::constructEvent($body, $signature, $this->settings->webhookSecret);
        } catch (SignatureVerificationException|UnexpectedValueException) {
            // The library's exception holds the whole event. It goes no further.
            throw new BadSignature("Stripe's library refused the event.");
        }

        $session = $event->data->object ?? null;

        if (!$session instanceof Session) {
            return null;
        }

        $status = match ($event->type) {
            Event::CHECKOUT_SESSION_COMPLETED => $session->payment_status === Session::PAYMENT_STATUS_PAID
                ? OrderStatus::Paid
                : null,
            Event::CHECKOUT_SESSION_ASYNC_PAYMENT_SUCCEEDED => OrderStatus::Paid,
            Event::CHECKOUT_SESSION_ASYNC_PAYMENT_FAILED => OrderStatus::Failed,
            Event::CHECKOUT_SESSION_EXPIRED => OrderStatus::Expired,
            default => null,
        };

        if ($status === null) {
            return null;
        }

        return new PaymentEvent(
            $event->id,
            $session->id,
            $status,
            $session->amount_total ?? 0,
            $session->currency ?? '',
        );
    }

    /**
     * @param array{name: string, description?: string} $product
     * @return array{
     *     quantity: int,
     *     price_data: array{
     *         currency: string,
     *         unit_amount: int,
     *         product_data: array{name: string, description?: string},
     *     },
     * }
     */
    private static function line(int $quantity, int $priceCents, array $product): array
    {
        return [
            'quantity' => $quantity,
            'price_data' => ['currency' => 'eur', 'unit_amount' => $priceCents, 'product_data' => $product],
        ];
    }

    /**
     * Stripe's message can quote a part of the key. Anything that looks like one is cut out.
     */
    private static function log(string $what, ApiErrorException $e): void
    {
        $message = preg_replace('/\b(sk|rk|rkcs|pk|whsec)_\S+/', '(hidden)', $e->getMessage());
        error_log("Stripe {$what}. {$message}");
    }
}
