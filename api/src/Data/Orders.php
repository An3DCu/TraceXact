<?php

declare(strict_types=1);

namespace TraceXact\Data;

use DateTimeImmutable;
use PDO;
use TraceXact\Ids\UuidV7;
use TraceXact\Services\Address;
use TraceXact\Services\EndedBy;
use TraceXact\Services\Order;
use TraceXact\Services\OrderStatus;
use TraceXact\Services\OrderStep;
use TraceXact\Services\TimelineStep;

/**
 * This class reads and writes the orders and order_lines tables. A query for a customer names the
 * account. A query for an event names the provider and its session. A new status or step adds a
 * line to the order's timeline.
 */
final readonly class Orders
{
    public function __construct(
        private Connection $db,
        private OrderSteps $steps,
    ) {}

    public function insert(Order $order, Address $address): void
    {
        $this->db->pdo()->prepare(
            'INSERT INTO orders (id, user_id, status, provider, delivery_cents, total_cents,'
            . ' name, street, postal_code, city, country, phone, created_at, expires_at)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        )->execute([
            $order->id,
            $order->userId,
            $order->status->value,
            $order->provider,
            $order->deliveryCents,
            $order->totalCents,
            $address->name,
            $address->street,
            $address->postalCode,
            $address->city,
            $address->country,
            $address->phone,
            Times::toSql($order->createdAt),
            Times::toSql($order->expiresAt),
        ]);
        $insert = $this->db->pdo()->prepare(
            'INSERT INTO order_lines (id, order_id, item_id, item_name, text, quantity, price_cents)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?)',
        );
        // Ids made in one millisecond have no order of their own. Sorted ids keep the lines' order.
        $ids = array_map(static fn(): string => UuidV7::generate(), $order->lines);
        sort($ids, SORT_STRING);

        foreach ($order->lines as $place => $line) {
            $insert->execute([
                $ids[$place],
                $order->id,
                $line['item_id'],
                $line['name'],
                $line['text'],
                $line['quantity'],
                $line['price_cents'],
            ]);
        }

        $this->steps->add($order->id, TimelineStep::Ordered, $order->userId, $order->createdAt);
    }

    /**
     * This method ends the account's pending orders. A newer one takes their place. It gives the
     * sessions they had.
     *
     * @param string $userId It holds 16 bytes.
     * @return list<string>
     */
    public function expirePending(string $userId, string $provider, DateTimeImmutable $now): array
    {
        $statement = $this->db->pdo()->prepare(
            "SELECT id, provider, session_id FROM orders WHERE user_id = ? AND status = 'pending' FOR UPDATE",
        );
        $statement->execute([$userId]);
        $sessions = [];

        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $this->expire(Rows::text($row, 'id'), EndedBy::NewerOrder, $now);

            if ($row['session_id'] !== null && Rows::text($row, 'provider') === $provider) {
                $sessions[] = Rows::text($row, 'session_id');
            }
        }

        return $sessions;
    }

    /**
     * This method ends pending orders whose mock session has run out. Stripe tells the shop about
     * its own sessions. The timeline gets the moment the session ended.
     *
     * No transaction may be open around this call. A deadlock runs it again.
     *
     * @param ?string $userId It holds 16 bytes. Null stands for every account.
     */
    public function expireRunOut(?string $userId, DateTimeImmutable $now): void
    {
        $statement = $this->db->pdo()->prepare(
            "SELECT id, expires_at FROM orders WHERE status = 'pending' AND provider = 'mock' AND expires_at < ?"
            . ($userId === null ? '' : ' AND user_id = ?'),
        );
        $statement->execute([Times::toSql($now), ...($userId === null ? [] : [$userId])]);

        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $id = Rows::text($row, 'id');
            $endedAt = Times::fromSql(Rows::text($row, 'expires_at'));
            Deadlocks::retry(fn(): bool => $this->db->transaction(
                fn(): bool => $this->expire($id, EndedBy::Time, $endedAt),
            ));
        }
    }

    /**
     * This method ends an order that is still pending. Call it inside a transaction.
     *
     * @param string $id It holds 16 bytes.
     * @return bool False means the order wasn't pending any longer.
     */
    public function expire(string $id, EndedBy $reason, DateTimeImmutable $at): bool
    {
        $update = $this->db->pdo()->prepare(
            "UPDATE orders SET status = 'expired', ended_by = ? WHERE id = ? AND status = 'pending'",
        );
        $update->execute([$reason->value, $id]);

        if ($update->rowCount() === 0) {
            return false;
        }

        $this->steps->add($id, $reason->line(), null, $at);

        return true;
    }

    /**
     * @param string $id It holds 16 bytes.
     * @return bool It says whether the order is still pending.
     */
    public function setSession(string $id, string $sessionId): bool
    {
        $this->db->pdo()->prepare('UPDATE orders SET session_id = ? WHERE id = ?')->execute([$sessionId, $id]);
        $statement = $this->db->pdo()->prepare("SELECT id FROM orders WHERE id = ? AND status = 'pending'");
        $statement->execute([$id]);

        return $statement->fetch() !== false;
    }

    /**
     * This method marks an order as declined. Call it inside a transaction. The caller has checked that
     * the order was pending.
     *
     * @param string $id It holds 16 bytes.
     */
    public function setFailed(string $id, DateTimeImmutable $now): void
    {
        $this->db->pdo()->prepare("UPDATE orders SET status = 'failed' WHERE id = ?")->execute([$id]);
        $this->steps->add($id, TimelineStep::Declined, null, $now);
    }

    /**
     * This method marks an order as paid. Call it inside a transaction. An order that had ended
     * loses its reason.
     *
     * @param string $id It holds 16 bytes.
     */
    public function setPaid(string $id, DateTimeImmutable $now): void
    {
        $this->db->pdo()->prepare("UPDATE orders SET status = 'paid', ended_by = NULL, paid_at = ? WHERE id = ?")
            ->execute([Times::toSql($now), $id]);
        $this->steps->add($id, TimelineStep::Paid, null, $now);
    }

    /**
     * This method moves a paid order one step on. Call it inside a transaction. The order has to
     * stand at the step before. Of two people who press at once only one moves it.
     *
     * @param string $id It holds 16 bytes.
     * @param string $personId It holds 16 bytes.
     * @return bool False means the step isn't the order's next one. It also stands for no such order.
     */
    public function move(string $id, OrderStep $step, string $personId, DateTimeImmutable $now): bool
    {
        $update = $this->db->pdo()->prepare(
            "UPDATE orders SET step = ? WHERE id = ? AND status = 'paid' AND step <=> ?",
        );
        $update->execute([$step->value, $id, $step->before()?->value]);

        if ($update->rowCount() === 0) {
            return false;
        }

        $this->steps->add($id, TimelineStep::from($step->value), $personId, $now);

        return true;
    }

    /**
     * @return ?string It's the account's id as 16 bytes. Null means no order has the session.
     */
    public function ownerOf(string $provider, string $sessionId): ?string
    {
        $row = $this->row('SELECT user_id FROM orders WHERE provider = ? AND session_id = ?', [$provider, $sessionId]);

        return $row === null ? null : Rows::text($row, 'user_id');
    }

    /**
     * This method reads the order of a session and locks it until the transaction ends.
     */
    public function lockBySession(string $provider, string $sessionId): ?Order
    {
        return $this->order(
            'SELECT * FROM orders WHERE provider = ? AND session_id = ? FOR UPDATE',
            [$provider, $sessionId],
        );
    }

    /**
     * @param string $userId It holds 16 bytes.
     */
    public function findBySession(string $userId, string $provider, string $sessionId): ?Order
    {
        return $this->order(
            'SELECT * FROM orders WHERE user_id = ? AND provider = ? AND session_id = ?',
            [$userId, $provider, $sessionId],
        );
    }

    /**
     * This method reads the account's newest orders. The newest comes first.
     *
     * @param string $userId It holds 16 bytes.
     * @return list<Order>
     */
    public function newest(string $userId, int $most): array
    {
        $statement = $this->db->pdo()->prepare(
            "SELECT * FROM orders WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT {$most}",
        );
        $statement->execute([$userId]);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        $lines = $this->lines(
            array_values(array_map(static fn(array $row): string => Rows::text($row, 'id'), $rows)),
        );

        return array_values(array_map(
            static fn(array $row): Order => self::read($row, $lines[bin2hex(Rows::text($row, 'id'))] ?? []),
            $rows,
        ));
    }

    /**
     * @param string $userId It holds 16 bytes.
     * @param string $id It holds 16 bytes.
     */
    public function find(string $userId, string $id): ?Order
    {
        return $this->order('SELECT * FROM orders WHERE user_id = ? AND id = ?', [$userId, $id]);
    }

    /**
     * @param string $userId It holds 16 bytes.
     * @param string $id It holds 16 bytes.
     */
    public function address(string $userId, string $id): ?Address
    {
        $row = $this->row(
            'SELECT name, street, postal_code, city, country, phone FROM orders WHERE user_id = ? AND id = ?',
            [$userId, $id],
        );

        return $row === null ? null : new Address(
            Rows::text($row, 'name'),
            Rows::text($row, 'street'),
            Rows::text($row, 'postal_code'),
            Rows::text($row, 'city'),
            Rows::text($row, 'country'),
            Rows::text($row, 'phone'),
        );
    }

    /**
     * This method reads an order of any account. Only the staff's routes may use it.
     *
     * @param string $id It holds 16 bytes.
     */
    public function ofAnyone(string $id): ?Order
    {
        return $this->order('SELECT * FROM orders WHERE id = ?', [$id]);
    }

    /**
     * @param list<string> $values
     */
    private function order(string $sql, array $values): ?Order
    {
        $row = $this->row($sql, $values);

        if ($row === null) {
            return null;
        }

        $id = Rows::text($row, 'id');

        return self::read($row, $this->lines([$id])[bin2hex($id)] ?? []);
    }

    /**
     * @param array<mixed> $row
     * @param list<array{item_id: string, name: string, text: string, quantity: int, price_cents: int}> $lines
     */
    private static function read(array $row, array $lines): Order
    {
        return new Order(
            Rows::text($row, 'id'),
            Rows::text($row, 'user_id'),
            OrderStatus::from(Rows::text($row, 'status')),
            $lines,
            Rows::number($row, 'delivery_cents'),
            Rows::number($row, 'total_cents'),
            Times::fromSql(Rows::text($row, 'created_at')),
            Times::fromSql(Rows::text($row, 'expires_at')),
            Rows::text($row, 'provider'),
            $row['session_id'] === null ? null : Rows::text($row, 'session_id'),
            $row['step'] === null ? null : OrderStep::from(Rows::text($row, 'step')),
            $row['ended_by'] === null ? null : EndedBy::from(Rows::text($row, 'ended_by')),
        );
    }

    /**
     * This method reads the lines of several orders at once.
     *
     * @param list<string> $orderIds Each holds 16 bytes.
     * @return array<string, list<array{
     *     item_id: string,
     *     name: string,
     *     text: string,
     *     quantity: int,
     *     price_cents: int,
     * }>> Each key is an order's id in hex.
     */
    private function lines(array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }

        $places = implode(', ', array_fill(0, count($orderIds), '?'));
        $statement = $this->db->pdo()->prepare(
            'SELECT order_id, item_id, item_name, text, quantity, price_cents FROM order_lines'
            . " WHERE order_id IN ({$places}) ORDER BY id",
        );
        $statement->execute($orderIds);
        $lines = [];

        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $lines[bin2hex(Rows::text($row, 'order_id'))][] = [
                'item_id' => Rows::text($row, 'item_id'),
                'name' => Rows::text($row, 'item_name'),
                'text' => Rows::text($row, 'text'),
                'quantity' => Rows::number($row, 'quantity'),
                'price_cents' => Rows::number($row, 'price_cents'),
            ];
        }

        return $lines;
    }

    /**
     * @param list<string> $values
     * @return ?array<mixed>
     */
    private function row(string $sql, array $values): ?array
    {
        $statement = $this->db->pdo()->prepare($sql);
        $statement->execute($values);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }
}
