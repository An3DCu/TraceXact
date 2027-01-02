<?php

declare(strict_types=1);

namespace TraceXact\Data;

use PDO;
use TraceXact\Services\EndedBy;
use TraceXact\Services\OrderStatus;
use TraceXact\Services\OrderStep;

/**
 * This class reads every account's orders for the staff's lists. The name is the account's own.
 */
final readonly class StaffOrders
{
    private const COLUMNS = 'SELECT orders.id, orders.status, orders.step, orders.ended_by, orders.created_at,'
        . ' orders.total_cents, users.name AS customer FROM orders JOIN users ON users.id = orders.user_id';

    public function __construct(
        private Connection $db,
    ) {}

    /**
     * This method reads the paid orders that haven't arrived. The oldest payment comes first.
     *
     * @param ?string $after It holds 16 bytes. The list goes on behind this order.
     * @return list<StaffOrderRow>
     */
    public function toDo(?string $after, int $most): array
    {
        $behind = $after === null ? '' : ' AND (orders.paid_at, orders.id) >'
            . ' (SELECT last.paid_at, last.id FROM orders AS last WHERE last.id = ?)';

        return $this->rows(
            self::COLUMNS . " WHERE orders.status = 'paid' AND (orders.step IS NULL OR orders.step <> 'delivered')"
            . "{$behind} ORDER BY orders.paid_at, orders.id LIMIT {$most}",
            $after,
        );
    }

    /**
     * This method reads every order. The newest comes first.
     *
     * @param ?string $after It holds 16 bytes. The list goes on behind this order.
     * @return list<StaffOrderRow>
     */
    public function all(?string $after, int $most): array
    {
        $behind = $after === null ? '' : ' WHERE (orders.created_at, orders.id) <'
            . ' (SELECT last.created_at, last.id FROM orders AS last WHERE last.id = ?)';

        return $this->rows(
            self::COLUMNS . "{$behind} ORDER BY orders.created_at DESC, orders.id DESC LIMIT {$most}",
            $after,
        );
    }

    /**
     * @param string $orderId It holds 16 bytes.
     */
    public function customer(string $orderId): string
    {
        $statement = $this->db->pdo()->prepare(
            'SELECT users.name FROM orders JOIN users ON users.id = orders.user_id WHERE orders.id = ?',
        );
        $statement->execute([$orderId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return Rows::text(is_array($row) ? $row : [], 'name');
    }

    /**
     * @return list<StaffOrderRow>
     */
    private function rows(string $sql, ?string $after): array
    {
        $statement = $this->db->pdo()->prepare($sql);
        $statement->execute($after === null ? [] : [$after]);

        return array_map(static fn(array $row): StaffOrderRow => new StaffOrderRow(
            Rows::text($row, 'id'),
            Rows::text($row, 'customer'),
            OrderStatus::from(Rows::text($row, 'status')),
            $row['step'] === null ? null : OrderStep::from(Rows::text($row, 'step')),
            $row['ended_by'] === null ? null : EndedBy::from(Rows::text($row, 'ended_by')),
            Times::fromSql(Rows::text($row, 'created_at')),
            Rows::number($row, 'total_cents'),
        ), array_values($statement->fetchAll(PDO::FETCH_ASSOC)));
    }
}
