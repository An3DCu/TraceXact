<?php

declare(strict_types=1);

namespace TraceXact\Data;

use DateTimeImmutable;
use PDO;
use TraceXact\Ids\UuidV7;
use TraceXact\Services\Address;
use TraceXact\Services\Order;
use TraceXact\Services\OrderStatus;

/**
 * This class reads and writes the orders and order_lines tables. A query for a customer names the
 * account. A query for an event names the provider and its session.
 */
final readonly class Orders
{
    public function __construct(
        private Connection $db,
    ) {}

    public function insert(Order $order, Address $address, string $provider): void
    {
        $this->db->pdo()->prepare(
            'INSERT INTO orders (id, user_id, status, provider, delivery_cents, total_cents,'
            . ' name, street, postal_code, city, country, phone, expires_at)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        )->execute([
            $order->id,
            $order->userId,
            $order->status->value,
            $provider,
            $order->deliveryCents,
            $order->totalCents,
            $address->name,
            $address->street,
            $address->postalCode,
            $address->city,
            $address->country,
            $address->phone,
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
    }

    /**
     * This method turns the account's pending orders expired. It gives the sessions they had.
     *
     * @param string $userId It holds 16 bytes.
     * @return list<string>
     */
    public function expirePending(string $userId, string $provider): array
    {
        $statement = $this->db->pdo()->prepare(
            "SELECT id, provider, session_id FROM orders WHERE user_id = ? AND status = 'pending' FOR UPDATE",
        );
        $statement->execute([$userId]);
        $sessions = [];

        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $this->setStatus(Rows::text($row, 'id'), OrderStatus::Expired);

            if ($row['session_id'] !== null && Rows::text($row, 'provider') === $provider) {
                $sessions[] = Rows::text($row, 'session_id');
            }
        }

        return $sessions;
    }

    /**
     * This method turns the account's pending orders expired when their mock session has run out.
     * Stripe tells the shop about its own sessions.
     *
     * @param string $userId It holds 16 bytes.
     */
    public function expireRunOut(string $userId, DateTimeImmutable $now): void
    {
        $this->db->pdo()->prepare(
            "UPDATE orders SET status = 'expired'"
            . " WHERE user_id = ? AND status = 'pending' AND provider = 'mock' AND expires_at < ?",
        )->execute([$userId, Times::toSql($now)]);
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
     * @param string $id It holds 16 bytes.
     */
    public function setStatus(string $id, OrderStatus $status): void
    {
        $this->db->pdo()->prepare('UPDATE orders SET status = ? WHERE id = ?')->execute([$status->value, $id]);
    }

    /**
     * @param string $id It holds 16 bytes.
     */
    public function setPaid(string $id, DateTimeImmutable $now): void
    {
        $this->db->pdo()->prepare("UPDATE orders SET status = 'paid', paid_at = ? WHERE id = ?")
            ->execute([Times::toSql($now), $id]);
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
     * @param list<string> $values
     */
    private function order(string $sql, array $values): ?Order
    {
        $row = $this->row($sql, $values);

        if ($row === null) {
            return null;
        }

        $id = Rows::text($row, 'id');

        return new Order(
            $id,
            Rows::text($row, 'user_id'),
            OrderStatus::from(Rows::text($row, 'status')),
            $this->lines($id),
            Rows::number($row, 'delivery_cents'),
            Rows::number($row, 'total_cents'),
            Times::fromSql(Rows::text($row, 'expires_at')),
        );
    }

    /**
     * @param string $orderId It holds 16 bytes.
     * @return list<array{item_id: string, name: string, text: string, quantity: int, price_cents: int}>
     */
    private function lines(string $orderId): array
    {
        $statement = $this->db->pdo()->prepare(
            'SELECT item_id, item_name, text, quantity, price_cents FROM order_lines WHERE order_id = ? ORDER BY id',
        );
        $statement->execute([$orderId]);
        $lines = [];

        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $lines[] = [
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
