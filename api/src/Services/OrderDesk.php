<?php

declare(strict_types=1);

namespace TraceXact\Services;

use DateTimeImmutable;
use TraceXact\Data\Connection;
use TraceXact\Data\Deadlocks;
use TraceXact\Data\Orders;
use TraceXact\Data\OrderSteps;
use TraceXact\Data\StaffOrderRow;
use TraceXact\Data\StaffOrders;
use TraceXact\Http\AfterAnswer;
use TraceXact\Time\Clock;

/**
 * This class is the staff's side of the orders. It reads any account's order and moves it on.
 * The customer gets a mail for each step. A mock session that has run out ends its order first.
 */
final readonly class OrderDesk
{
    public const MOST = 50;

    public function __construct(
        private Connection $db,
        private Orders $orders,
        private OrderSteps $steps,
        private StaffOrders $lists,
        private Clock $clock,
        private AfterAnswer $afterAnswer,
        private OrderMails $mails,
    ) {}

    /**
     * @param bool $onlyToDo True gives the paid orders that haven't arrived. False gives every order.
     * @param ?string $after It holds 16 bytes. The list goes on behind this order.
     * @return array{list<StaffOrderRow>, bool} The second value says whether the list goes on.
     */
    public function list(bool $onlyToDo, ?string $after): array
    {
        $this->orders->expireRunOut(null, $this->clock->now());
        // One more than the page shows that the list goes on.
        $rows = $onlyToDo
            ? $this->lists->toDo($after, self::MOST + 1)
            : $this->lists->all($after, self::MOST + 1);

        return [array_slice($rows, 0, self::MOST), count($rows) > self::MOST];
    }

    /**
     * @param string $id It holds 16 bytes.
     * @return ?array{
     *     order: Order,
     *     customer: string,
     *     address: Address,
     *     steps: list<array{step: TimelineStep, at: DateTimeImmutable, by: ?string}>,
     * } Null means there's no such order.
     */
    public function find(string $id): ?array
    {
        $this->orders->expireRunOut(null, $this->clock->now());

        // One transaction reads one moment. A step taken meanwhile shows in every part or in none.
        return $this->db->transaction(function () use ($id): ?array {
            $order = $this->orders->ofAnyone($id);
            $address = $order === null ? null : $this->orders->address($order->userId, $id);

            return $order === null || $address === null ? null : [
                'order' => $order,
                'customer' => $this->lists->customer($id),
                'address' => $address,
                'steps' => $this->steps->of($id),
            ];
        });
    }

    /**
     * @param string $id It holds 16 bytes.
     * @param string $personId It holds 16 bytes.
     * @return bool False means the step isn't the order's next one. It also stands for no such order.
     */
    public function move(string $id, OrderStep $step, string $personId): bool
    {
        $isMoved = Deadlocks::retry(fn(): bool => $this->db->transaction(
            fn(): bool => $this->orders->move($id, $step, $personId, $this->clock->now()),
        ));

        if ($isMoved) {
            $this->afterAnswer->add(fn() => $this->mails->send($id, $step));
        }

        return $isMoved;
    }
}
