<?php

declare(strict_types=1);

namespace TraceXact\Routes;

use Closure;
use DateTimeInterface;
use DateTimeZone;
use flight\Engine;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
use TraceXact\Http\Refusal;
use TraceXact\Http\Reply;
use TraceXact\Ids\UuidV7;
use TraceXact\Security\Limit;
use TraceXact\Security\RateLimiter;
use TraceXact\Security\SignedIn;
use TraceXact\Services\CustomerOrders;
use TraceXact\Services\Order;

/**
 * This class holds the routes of the signed-in account's own orders. Another account's order gets
 * the same 404 as an order that doesn't exist.
 */
final readonly class OrderRoutes
{
    public function __construct(
        private Engine $app,
        private CustomerOrders $orders,
        private RateLimiter $limiter,
        private SignedIn $signedIn,
    ) {}

    public function register(): void
    {
        /** @var array<string, Closure> $routes */
        $routes = [
            'GET /api/orders' => $this->list(...),
            'GET /api/orders/@id' => $this->read(...),
        ];

        foreach ($routes as $route => $handler) {
            $this->app->route($route, Reply::guarded($this->app, $handler));
        }
    }

    #[OA\Get(
        path: '/api/orders',
        operationId: 'listOrders',
        summary: 'This lists your orders.',
        security: [['accessToken' => []]],
        tags: ['Orders'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'These are your newest orders. The newest comes first.',
                content: new OA\JsonContent(ref: '#/components/schemas/OrderList'),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/SignInFirst'),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyTries'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
    private function list(): void
    {
        $orders = $this->orders->newest($this->reader());
        Reply::json($this->app, 200, ['items' => array_map($this->shape(...), $orders)]);
    }

    #[OA\Get(
        path: '/api/orders/{id}',
        operationId: 'readOrder',
        summary: 'This reads one of your orders.',
        security: [['accessToken' => []]],
        tags: ['Orders'],
        parameters: [
            new OA\PathParameter(name: 'id', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'This is your order with its address.',
                content: new OA\JsonContent(ref: '#/components/schemas/OrderWithAddress'),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/SignInFirst'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyTries'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
    private function read(string $id): void
    {
        $userId = $this->reader();

        try {
            $bytes = UuidV7::fromText($id);
        } catch (InvalidArgumentException) {
            throw new Refusal(404);
        }

        [$order, $address] = $this->orders->find($userId, $bytes) ?? throw new Refusal(404);

        Reply::json($this->app, 200, $this->shape($order) + ['address' => [
            'name' => $address->name,
            'street' => $address->street,
            'postal_code' => $address->postalCode,
            'city' => $address->city,
            'country' => $address->country,
            'phone' => $address->phone,
        ]]);
    }

    /**
     * This method counts the read and gives the account that asks. A read that ends in 404 counts
     * too.
     *
     * @return string It holds 16 bytes.
     */
    private function reader(): string
    {
        $userId = $this->signedIn->user()->id;
        $wait = $this->limiter->take([[Limit::Orders, UuidV7::toText($userId)]]);

        if ($wait > 0) {
            throw Refusal::tooMany($wait);
        }

        return $userId;
    }

    /**
     * @return array<string, mixed>
     */
    private function shape(Order $order): array
    {
        return [
            'id' => UuidV7::toText($order->id),
            'status' => $order->status->value,
            'created_at' => $order->createdAt->setTimezone(new DateTimeZone('UTC'))->format(DateTimeInterface::ATOM),
            'lines' => array_map(static fn(array $line): array => [
                'name' => $line['name'],
                'text' => $line['text'],
                'quantity' => $line['quantity'],
                'price_cents' => $line['price_cents'],
            ], $order->lines),
            'delivery_cents' => $order->deliveryCents,
            'total_cents' => $order->totalCents,
            'payment_url' => $this->orders->paymentPage($order),
        ];
    }
}
