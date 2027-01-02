<?php

declare(strict_types=1);

namespace TraceXact\Routes;

use Closure;
use flight\Engine;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
use TraceXact\Data\StaffOrderRow;
use TraceXact\Http\JsonBody;
use TraceXact\Http\Problem;
use TraceXact\Http\Refusal;
use TraceXact\Http\Reply;
use TraceXact\Ids\UuidV7;
use TraceXact\Security\StaffOnly;
use TraceXact\Services\AccountRules;
use TraceXact\Services\OrderDesk;
use TraceXact\Services\OrderStatus;
use TraceXact\Services\OrderStep;

/**
 * This class holds the routes of the staff and the admin. StaffOnly runs first in each of them
 * (403 and 429). Then the query or the body is checked (400). An unknown order follows (404). A step
 * that isn't the order's next one comes last (409).
 */
final readonly class StaffRoutes
{
    private const PICK_A_LIST = 'Use to_do or all.';
    private const SEND_AN_ID = "Send an order's id.";
    private const PICK_A_STEP = 'Use making, sent or delivered.';

    public function __construct(
        private Engine $app,
        private OrderDesk $orders,
        private StaffOnly $staff,
    ) {}

    public function register(): void
    {
        /** @var array<string, Closure> $routes */
        $routes = [
            'GET /api/staff/orders' => $this->list(...),
            'GET /api/staff/orders/@id' => $this->read(...),
            'POST /api/staff/orders/@id/step' => $this->move(...),
        ];

        foreach ($routes as $route => $handler) {
            $this->app->route($route, Reply::guarded($this->app, $handler));
        }
    }

    #[OA\Get(
        path: '/api/staff/orders',
        operationId: 'listStaffOrders',
        summary: 'This lists the orders for the staff.',
        security: [['accessToken' => []]],
        tags: ['Staff'],
        parameters: [
            new OA\QueryParameter(
                name: 'show',
                description: 'to_do gives the paid orders that haven\'t arrived. all gives every order.',
                schema: new OA\Schema(type: 'string', default: 'to_do', enum: ['to_do', 'all']),
            ),
            new OA\QueryParameter(
                name: 'after',
                description: 'The list goes on behind the order with this id.',
                schema: new OA\Schema(type: 'string', format: 'uuid'),
            ),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'These are up to 50 orders. to_do starts with the oldest payment. all starts with the'
                    . ' newest order.',
                content: new OA\JsonContent(ref: '#/components/schemas/StaffOrderList'),
            ),
            new OA\Response(response: 400, ref: '#/components/responses/FieldProblems'),
            new OA\Response(response: 401, ref: '#/components/responses/SignInFirst'),
            new OA\Response(response: 403, ref: '#/components/responses/StaffOnly'),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyTries'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
    private function list(): void
    {
        $this->staff->read();
        $query = $this->app->request()->query;
        $show = $query['show'] ?? 'to_do';
        $after = $query['after'] ?? null;
        $problems = [];

        if ($show !== 'to_do' && $show !== 'all') {
            $problems[] = ['field' => 'show', 'code' => 'invalid', 'detail' => self::PICK_A_LIST];
        }

        $afterId = null;

        if ($after !== null) {
            try {
                $afterId = UuidV7::fromText(is_string($after) ? $after : '');
            } catch (InvalidArgumentException) {
                $problems[] = ['field' => 'after', 'code' => 'invalid', 'detail' => self::SEND_AN_ID];
            }
        }

        if ($problems !== []) {
            throw new Refusal(400, problems: $problems);
        }

        [$rows, $more] = $this->orders->list($show === 'to_do', $afterId);

        Reply::json($this->app, 200, [
            'items' => array_map(static fn(StaffOrderRow $row): array => [
                'id' => UuidV7::toText($row->id),
                'customer' => $row->customer,
                'status' => $row->status->value,
                'step' => $row->step?->value,
                'ended_by' => $row->endedBy?->value,
                'created_at' => OrderShapes::moment($row->createdAt),
                'total_cents' => $row->totalCents,
            ], $rows),
            'more' => $more,
        ]);
    }

    #[OA\Get(
        path: '/api/staff/orders/{id}',
        operationId: 'readStaffOrder',
        summary: 'This reads one order for the staff.',
        security: [['accessToken' => []]],
        tags: ['Staff'],
        parameters: [
            new OA\PathParameter(name: 'id', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'This is the order with its address and its timeline.',
                content: new OA\JsonContent(ref: '#/components/schemas/StaffOrderPage'),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/SignInFirst'),
            new OA\Response(response: 403, ref: '#/components/responses/StaffOnly'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyTries'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
    private function read(string $id): void
    {
        $this->staff->read();
        $this->send(self::bytes($id));
    }

    #[OA\Post(
        path: '/api/staff/orders/{id}/step',
        operationId: 'moveOrder',
        summary: 'This moves a paid order one step on.',
        description: "A step can't be skipped or taken back. The Origin header must be the shop's own address.",
        security: [['accessToken' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/NextStep'),
        ),
        tags: ['Staff'],
        parameters: [
            new OA\PathParameter(name: 'id', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'The order took the step.',
                content: new OA\JsonContent(ref: '#/components/schemas/StaffOrderPage'),
            ),
            new OA\Response(response: 400, ref: '#/components/responses/FieldProblems'),
            new OA\Response(response: 401, ref: '#/components/responses/SignInFirst'),
            new OA\Response(response: 403, ref: '#/components/responses/StaffOnly'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 409, ref: '#/components/responses/AnotherStep'),
            new OA\Response(response: 413, ref: '#/components/responses/TooLarge'),
            new OA\Response(response: 415, ref: '#/components/responses/NotJson'),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyTries'),
            new OA\Response(response: 500, ref: '#/components/responses/ServerError'),
        ],
    )]
    private function move(string $id): void
    {
        $person = $this->staff->write();
        $step = self::step(JsonBody::fields($this->app->request()));
        $bytes = self::bytes($id);

        if (!$this->orders->move($bytes, $step, $person->id)) {
            throw $this->orders->find($bytes) === null
                ? new Refusal(404)
                : new Refusal(409, Problem::ANOTHER_STEP);
        }

        $this->send($bytes);
    }

    /**
     * @param string $id It holds 16 bytes.
     */
    private function send(string $id): void
    {
        $found = $this->orders->find($id) ?? throw new Refusal(404);
        $order = $found['order'];

        Reply::json($this->app, 200, [
            'id' => UuidV7::toText($order->id),
            'customer' => $found['customer'],
            'status' => $order->status->value,
            'step' => $order->step?->value,
            'ended_by' => $order->endedBy?->value,
            'created_at' => OrderShapes::moment($order->createdAt),
            'total_cents' => $order->totalCents,
            'delivery_cents' => $order->deliveryCents,
            'next_step' => $order->status === OrderStatus::Paid ? OrderStep::after($order->step)?->value : null,
            'lines' => OrderShapes::lines($order),
            'address' => OrderShapes::address($found['address']),
            'steps' => OrderShapes::stepsWithNames($found['steps']),
        ]);
    }

    /**
     * @param array<string, mixed> $fields
     */
    private static function step(array $fields): OrderStep
    {
        $problems = [];
        $sent = $fields['step'] ?? null;
        $step = is_string($sent) ? OrderStep::tryFrom($sent) : null;

        if ($step === null) {
            $code = $sent === null ? 'missing' : 'invalid';
            $problems[] = ['field' => 'step', 'code' => $code, 'detail' => self::PICK_A_STEP];
        }

        foreach (array_keys($fields) as $field) {
            if ($field !== 'step') {
                $problems[] = [
                    'field' => (string) $field,
                    'code' => 'unknown',
                    'detail' => AccountRules::NOT_USED_HERE,
                ];
            }
        }

        if ($step === null || $problems !== []) {
            throw new Refusal(400, problems: $problems);
        }

        return $step;
    }

    /**
     * @return string It holds 16 bytes.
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
