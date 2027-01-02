<?php

declare(strict_types=1);

namespace TraceXact\Data;

use DateTimeImmutable;
use PDO;
use TraceXact\Services\TimelineStep;

/**
 * This class reads and writes the order_steps table. It's each order's timeline.
 */
final readonly class OrderSteps
{
    public function __construct(
        private Connection $db,
    ) {}

    /**
     * @param string $orderId It holds 16 bytes.
     * @param ?string $personId It holds 16 bytes. Null stands for a payment or an order's end.
     */
    public function add(string $orderId, TimelineStep $step, ?string $personId, DateTimeImmutable $at): void
    {
        $this->db->pdo()->prepare(
            'INSERT INTO order_steps (order_id, step, person_id, happened_at) VALUES (?, ?, ?, ?)',
        )->execute([$orderId, $step->value, $personId, Times::toSql($at)]);
    }

    /**
     * This method reads an order's timeline. The first step comes first.
     *
     * @param string $orderId It holds 16 bytes.
     * @return list<array{step: TimelineStep, at: DateTimeImmutable, by: ?string}> by is a person's
     * name. Only staff may see it.
     */
    public function of(string $orderId): array
    {
        $statement = $this->db->pdo()->prepare(
            'SELECT order_steps.step, order_steps.happened_at, users.name FROM order_steps'
            . ' LEFT JOIN users ON users.id = order_steps.person_id'
            . ' WHERE order_steps.order_id = ? ORDER BY order_steps.id',
        );
        $statement->execute([$orderId]);

        return array_map(static fn(array $row): array => [
            'step' => TimelineStep::from(Rows::text($row, 'step')),
            'at' => Times::fromSql(Rows::text($row, 'happened_at')),
            'by' => $row['name'] === null ? null : Rows::text($row, 'name'),
        ], array_values($statement->fetchAll(PDO::FETCH_ASSOC)));
    }
}
