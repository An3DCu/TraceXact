<?php

declare(strict_types=1);

namespace TraceXact\Routes;

use Closure;
use DateTimeInterface;
use DateTimeZone;
use flight\Engine;
use flight\net\Request;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
use TraceXact\Http\JsonBody;
use TraceXact\Http\Problem;
use TraceXact\Http\Refusal;
use TraceXact\Http\Reply;
use TraceXact\Ids\UuidV7;
use TraceXact\Payments\BadSignature;
use TraceXact\Payments\PaymentPageClosed;
use TraceXact\Payments\PaymentProvider;
use TraceXact\Security\Limit;
use TraceXact\Security\RateLimiter;
use TraceXact\Security\SameOrigin;
use TraceXact\Security\SignedIn;
use TraceXact\Services\AddressRules;
use TraceXact\Services\Checkout;
use TraceXact\Services\EmptyCart;
use TraceXact\Services\MockPayments;
use TraceXact\Services\OrderStatus;
use TraceXact\Services\PaymentEvents;
use TraceXact\Services\PaymentOver;

/**
 * This class holds checkout, the mock provider's page and the webhook.
 *
 * The webhook is the only open one. An event's signature takes the place of a sign-in there. The
 * mock's routes answer 404 while another provider takes the payments.
 */
final readonly class PaymentRoutes
{
    /**
     * @param ?MockPayments $mock It's null while another provider takes the payments.
     */
    public function __construct(
        private Engine $app,
        private Checkout $checkout,
        private PaymentEvents $events,
        private PaymentProvider $provider,
        private ?MockPayments $mock,
        private RateLimiter $limiter,
        private SignedIn $signedIn,
        private SameOrigin $origin,
    ) {}

    public function register(): void
    {
        /** @var array<string, Closure> $routes */
        $routes = [
            'POST /api/checkout' => $this->start(...),
            'GET /api/payments/mock/@id' => $this->read(...),
            'POST /api/payments/mock/@id/pay' => $this->pay(...),
            'POST /api/payments/mock/@id/decline' => $this->decline(...),
            'POST /api/payments/webhook' => $this->webhook(...),
        ];

        foreach ($routes as $route => $handler) {
            $this->app->route($route, Reply::guarded($this->app, $handler));
        }
    }

    #[OA\Post(
        path: '/api/checkout',
        operationId: 'checkout',
        summary: 'This turns your cart into an order and starts its payment.',
        description: "The Origin header must be the shop's own address.",
        security: [['accessToken' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/Address'),
        ),
        tags: ['Payments'],
        responses: [
            new OA\Response(
                response: 201,
                description: 'The order is made. Its payment page waits at payment_url.',
                content: new OA\JsonContent(ref: '#/components/schemas/CheckoutStarted'),
            ),
            new OA\Response(response: 400, ref: '#/components/responses/CheckoutProblems'),
            new OA\Response(response: 401, ref: '#/components/responses/SignInFirst'),
            new OA\Response(response: 403, ref: '#/components/responses/NotFromShop'),
            new OA\Response(response: 409, ref: '#/components/responses/PaymentOver'),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 415, ref: '#/components/responses/NotJson'),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyTries'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
            new OA\Response(response: 503, ref: '#/components/responses/NoPaymentPage'),
        ],
    )]
    private function start(): void
    {
        $this->checkOrigin();
        $address = AddressRules::address(JsonBody::fields($this->app->request()));
        $userId = $this->signedIn->user()->id;
        $this->limit(Limit::Checkout, UuidV7::toText($userId));

        try {
            [$order, $page] = $this->checkout->start($userId, $address);
        } catch (EmptyCart) {
            throw new Refusal(400, Problem::CART_EMPTY);
        } catch (PaymentPageClosed) {
            throw new Refusal(503, Problem::NO_PAYMENT_PAGE);
        } catch (PaymentOver) {
            throw new Refusal(409, Problem::PAYMENT_OVER);
        }

        Reply::json($this->app, 201, [
            'order_id' => UuidV7::toText($order->id),
            'payment_url' => $page->url,
        ]);
    }

    #[OA\Get(
        path: '/api/payments/mock/{id}',
        operationId: 'mockPayment',
        summary: 'This reads a test payment.',
        security: [['accessToken' => []]],
        tags: ['Payments'],
        parameters: [
            new OA\PathParameter(name: 'id', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: "This is the test payment with its order's lines.",
                content: new OA\JsonContent(ref: '#/components/schemas/MockPayment'),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/SignInFirst'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
    private function read(string $id): void
    {
        $order = $this->mock($id)->find($this->signedIn->user()->id, $id) ?? throw new Refusal(404);

        Reply::json($this->app, 200, [
            'id' => $id,
            'status' => $order->status->value,
            'lines' => array_map(static fn(array $line): array => [
                'name' => $line['name'],
                'text' => $line['text'],
                'quantity' => $line['quantity'],
                'price_cents' => $line['price_cents'],
            ], $order->lines),
            'delivery_cents' => $order->deliveryCents,
            'total_cents' => $order->totalCents,
            'expires_at' => $order->expiresAt->setTimezone(new DateTimeZone('UTC'))->format(DateTimeInterface::ATOM),
        ]);
    }

    #[OA\Post(
        path: '/api/payments/mock/{id}/pay',
        operationId: 'payMock',
        summary: 'This pays a test payment.',
        description: "The Origin header must be the shop's own address.",
        security: [['accessToken' => []]],
        tags: ['Payments'],
        parameters: [
            new OA\PathParameter(name: 'id', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'The order is paid.',
                content: new OA\JsonContent(ref: '#/components/schemas/PaymentResult'),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/SignInFirst'),
            new OA\Response(response: 403, ref: '#/components/responses/NotFromShop'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 409, ref: '#/components/responses/PaymentOver'),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
    private function pay(string $id): void
    {
        $this->send($id, OrderStatus::Paid);
    }

    #[OA\Post(
        path: '/api/payments/mock/{id}/decline',
        operationId: 'declineMock',
        summary: 'This declines a test payment.',
        description: "The Origin header must be the shop's own address.",
        security: [['accessToken' => []]],
        tags: ['Payments'],
        parameters: [
            new OA\PathParameter(name: 'id', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'The order is declined. A paid order stays paid.',
                content: new OA\JsonContent(ref: '#/components/schemas/PaymentResult'),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/SignInFirst'),
            new OA\Response(response: 403, ref: '#/components/responses/NotFromShop'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 409, ref: '#/components/responses/PaymentOver'),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
    private function decline(string $id): void
    {
        $this->send($id, OrderStatus::Failed);
    }

    #[OA\Post(
        path: '/api/payments/webhook',
        operationId: 'paymentWebhook',
        summary: 'This takes a signed payment event.',
        description: "The active provider's header is needed.",
        requestBody: new OA\RequestBody(
            description: "This is the provider's event as it was signed.",
            required: true,
            content: new OA\JsonContent(type: 'object'),
        ),
        tags: ['Payments'],
        parameters: [
            new OA\HeaderParameter(name: 'Mock-Signature', schema: new OA\Schema(type: 'string')),
            new OA\HeaderParameter(name: 'Stripe-Signature', schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 204, description: 'The event is taken.'),
            new OA\Response(response: 400, ref: '#/components/responses/BadSignature'),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyTries'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
    private function webhook(): void
    {
        // The try counts before the signature is checked. A forged event can't be tried without end.
        $this->limit(Limit::Webhook, $this->app->request()->ip);

        try {
            $this->events->handle(
                $this->app->request()->getBody(),
                Request::getHeader($this->provider->signatureHeader()),
            );
        } catch (BadSignature) {
            throw new Refusal(400, Problem::BAD_SIGNATURE);
        }

        $this->app->response()->status(204);
    }

    private function send(string $id, OrderStatus $status): void
    {
        $mock = $this->mock($id);
        $this->checkOrigin();

        try {
            $now = $mock->send($this->signedIn->user()->id, $id, $status) ?? throw new Refusal(404);
        } catch (PaymentOver) {
            throw new Refusal(409, Problem::PAYMENT_OVER);
        }

        Reply::json($this->app, 200, ['status' => $now->value]);
    }

    /**
     * This method gives the mock's buttons for a session. A malformed id gets 404.
     */
    private function mock(string $id): MockPayments
    {
        try {
            UuidV7::fromText($id);
        } catch (InvalidArgumentException) {
            throw new Refusal(404);
        }

        return $this->mock ?? throw new Refusal(404);
    }

    private function limit(Limit $limit, string $subject): void
    {
        $wait = $this->limiter->take([[$limit, $subject]]);

        if ($wait > 0) {
            throw Refusal::tooMany($wait);
        }
    }

    /**
     * @throws Refusal The status is 403.
     */
    private function checkOrigin(): void
    {
        if (!$this->origin->fromShop()) {
            throw new Refusal(403, Problem::NOT_FROM_SHOP);
        }
    }
}
