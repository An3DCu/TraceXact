<?php

declare(strict_types=1);

namespace TraceXact\Routes;

use Closure;
use flight\Engine;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
use TraceXact\Http\JsonBody;
use TraceXact\Http\Problem;
use TraceXact\Http\Refusal;
use TraceXact\Http\Reply;
use TraceXact\Ids\UuidV7;
use TraceXact\Security\SameOrigin;
use TraceXact\Security\SignedIn;
use TraceXact\Services\Cart;
use TraceXact\Services\CartFull;
use TraceXact\Services\CartRules;
use TraceXact\Services\UnknownItem;

/**
 * This class holds the routes of the signed-in account's own cart. Every answer is the whole cart.
 *
 * No route takes an account's id. Another account's line gets the same 404 as a line that doesn't
 * exist. A change must come from the shop's own pages.
 */
final readonly class CartRoutes
{
    public function __construct(
        private Engine $app,
        private Cart $cart,
        private SignedIn $signedIn,
        private SameOrigin $origin,
    ) {}

    public function register(): void
    {
        /** @var array<string, Closure> $routes */
        $routes = [
            'GET /api/cart' => $this->read(...),
            'POST /api/cart/lines' => $this->add(...),
            'PATCH /api/cart/lines/@id' => $this->change(...),
            'DELETE /api/cart/lines/@id' => $this->remove(...),
            'POST /api/cart/merge' => $this->merge(...),
        ];

        foreach ($routes as $route => $handler) {
            $this->app->route($route, Reply::guarded($this->app, $handler));
        }
    }

    #[OA\Get(
        path: '/api/cart',
        operationId: 'cart',
        summary: 'This reads your cart.',
        security: [['accessToken' => []]],
        tags: ['Cart'],
        responses: [
            new OA\Response(
                response: 200,
                description: "This is your cart at today's prices.",
                content: new OA\JsonContent(ref: '#/components/schemas/Cart'),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/SignInFirst'),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
    private function read(): void
    {
        Reply::json($this->app, 200, $this->cart->read($this->signedIn->user()->id));
    }

    #[OA\Post(
        path: '/api/cart/lines',
        operationId: 'addCartLine',
        summary: 'This adds a line to your cart.',
        description: "The Origin header must be the shop's own address.",
        security: [['accessToken' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/CartLineFields'),
        ),
        tags: ['Cart'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'This is your cart with the line. A line it already held gets the quantity added.'
                    . ' It stops at 10.',
                content: new OA\JsonContent(ref: '#/components/schemas/Cart'),
            ),
            new OA\Response(response: 400, ref: '#/components/responses/CartProblems'),
            new OA\Response(response: 401, ref: '#/components/responses/SignInFirst'),
            new OA\Response(response: 403, ref: '#/components/responses/NotFromShop'),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 415, ref: '#/components/responses/NotJson'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
    private function add(): void
    {
        $this->checkOrigin();
        $line = CartRules::line(JsonBody::fields($this->app->request()));

        try {
            $this->cart->add($this->signedIn->user()->id, $line);
        } catch (CartFull) {
            throw CartRules::full();
        } catch (UnknownItem) {
            throw CartRules::unknownItem('item_id');
        }

        $this->read();
    }

    #[OA\Patch(
        path: '/api/cart/lines/{id}',
        operationId: 'changeCartLine',
        summary: "This changes a line's quantity.",
        description: "The Origin header must be the shop's own address.",
        security: [['accessToken' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/CartQuantity'),
        ),
        tags: ['Cart'],
        parameters: [
            new OA\PathParameter(name: 'id', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'This is your cart with the new quantity.',
                content: new OA\JsonContent(ref: '#/components/schemas/Cart'),
            ),
            new OA\Response(response: 400, ref: '#/components/responses/FieldProblems'),
            new OA\Response(response: 401, ref: '#/components/responses/SignInFirst'),
            new OA\Response(response: 403, ref: '#/components/responses/NotFromShop'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 415, ref: '#/components/responses/NotJson'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
    private function change(string $id): void
    {
        $this->checkOrigin();
        $quantity = CartRules::quantity(JsonBody::fields($this->app->request()));

        if (!$this->cart->setQuantity($this->signedIn->user()->id, self::bytes($id), $quantity)) {
            throw new Refusal(404);
        }

        $this->read();
    }

    #[OA\Delete(
        path: '/api/cart/lines/{id}',
        operationId: 'removeCartLine',
        summary: 'This takes a line out of your cart.',
        description: "The Origin header must be the shop's own address.",
        security: [['accessToken' => []]],
        tags: ['Cart'],
        parameters: [
            new OA\PathParameter(name: 'id', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'This is your cart without the line.',
                content: new OA\JsonContent(ref: '#/components/schemas/Cart'),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/SignInFirst'),
            new OA\Response(response: 403, ref: '#/components/responses/NotFromShop'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
    private function remove(string $id): void
    {
        $this->checkOrigin();

        if (!$this->cart->remove($this->signedIn->user()->id, self::bytes($id))) {
            throw new Refusal(404);
        }

        $this->read();
    }

    #[OA\Post(
        path: '/api/cart/merge',
        operationId: 'mergeGuestCart',
        summary: "This moves a guest's lines into your cart.",
        description: "The Origin header must be the shop's own address.",
        security: [['accessToken' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/GuestCart'),
        ),
        tags: ['Cart'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'This is your cart with every line that was sent.',
                content: new OA\JsonContent(ref: '#/components/schemas/Cart'),
            ),
            new OA\Response(response: 400, ref: '#/components/responses/CartProblems'),
            new OA\Response(response: 401, ref: '#/components/responses/SignInFirst'),
            new OA\Response(response: 403, ref: '#/components/responses/NotFromShop'),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 415, ref: '#/components/responses/NotJson'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
    private function merge(): void
    {
        $this->checkOrigin();
        $move = CartRules::guestMove(JsonBody::fields($this->app->request()));

        try {
            $this->cart->move($this->signedIn->user()->id, $move);
        } catch (CartFull) {
            throw CartRules::noRoom();
        } catch (UnknownItem $e) {
            throw CartRules::unknownItem("lines.{$e->place}.item_id");
        }

        $this->read();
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

    /**
     * This method turns the path's id into 16 bytes. A malformed id gets 404.
     */
    private static function bytes(string $id): string
    {
        try {
            return UuidV7::fromText($id);
        } catch (InvalidArgumentException) {
            throw new Refusal(404);
        }
    }
}
