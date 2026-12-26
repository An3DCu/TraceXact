<?php

declare(strict_types=1);

namespace TraceXact\Data;

use PDO;
use PDOException;
use TraceXact\Ids\UuidV7;
use TraceXact\Services\CartLine;
use TraceXact\Services\UnknownItem;

/**
 * This class reads and writes the carts, cart_lines and cart_moves tables. Every query names the
 * account, its locked cart or a line of that cart.
 */
final readonly class Carts
{
    /** This is MySQL's error number for a row that points at a missing one. */
    private const NO_SUCH_ROW = 1452;

    public function __construct(
        private Connection $db,
    ) {}

    /**
     * This method makes the account's cart if it has none. It locks the cart until the transaction
     * ends. Two changes to one cart then take turns.
     *
     * @param string $userId It holds 16 bytes.
     * @return string It's the cart's id as 16 bytes.
     */
    public function lock(string $userId): string
    {
        $this->db->pdo()->prepare(
            'INSERT INTO carts (id, user_id) VALUES (?, ?) ON DUPLICATE KEY UPDATE user_id = carts.user_id',
        )->execute([UuidV7::generate(), $userId]);

        $statement = $this->db->pdo()->prepare('SELECT id FROM carts WHERE user_id = ? FOR UPDATE');
        $statement->execute([$userId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return Rows::text(is_array($row) ? $row : [], 'id');
    }

    /**
     * @param string $cartId It holds 16 bytes.
     * @param string $key It holds 16 bytes.
     * @return bool It says whether a move with this key is in the cart already.
     */
    public function hasMove(string $cartId, string $key): bool
    {
        $statement = $this->db->pdo()->prepare('SELECT move_id FROM cart_moves WHERE cart_id = ? AND move_id = ?');
        $statement->execute([$cartId, $key]);

        return $statement->fetch() !== false;
    }

    /**
     * @param string $cartId It holds 16 bytes.
     * @param string $key It holds 16 bytes.
     */
    public function keepMove(string $cartId, string $key): void
    {
        $this->db->pdo()->prepare('INSERT INTO cart_moves (cart_id, move_id) VALUES (?, ?)')
            ->execute([$cartId, $key]);
    }

    /**
     * This method reads the lines in the order they were added. The names and prices are today's.
     *
     * @param string $userId It holds 16 bytes.
     * @return list<array{
     *     id: string,
     *     item: array{id: string, name: string, price_cents: int},
     *     text: string,
     *     quantity: int,
     * }>
     */
    public function lines(string $userId): array
    {
        $statement = $this->db->pdo()->prepare(
            'SELECT cart_lines.id, cart_lines.text, cart_lines.quantity,'
            . ' catalog_items.id AS item_id, catalog_items.name, catalog_items.price_cents'
            . ' FROM carts'
            . ' JOIN cart_lines ON cart_lines.cart_id = carts.id'
            . ' JOIN catalog_items ON catalog_items.id = cart_lines.item_id'
            . ' WHERE carts.user_id = ? ORDER BY cart_lines.id',
        );
        $statement->execute([$userId]);

        return array_values(array_map(self::line(...), $statement->fetchAll(PDO::FETCH_ASSOC)));
    }

    /**
     * @param string $cartId It holds 16 bytes.
     */
    public function count(string $cartId): int
    {
        $statement = $this->db->pdo()->prepare('SELECT COUNT(*) AS line_count FROM cart_lines WHERE cart_id = ?');
        $statement->execute([$cartId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return Rows::number(is_array($row) ? $row : [], 'line_count');
    }

    /**
     * This method adds the quantity to the line with the same item and the same text. The sum stops
     * at the most a line allows.
     *
     * @param string $cartId It holds 16 bytes.
     * @return bool It says whether the cart holds such a line.
     */
    public function addToMatch(string $cartId, CartLine $line, int $most): bool
    {
        $find = $this->db->pdo()->prepare('SELECT id FROM cart_lines WHERE cart_id = ? AND item_id = ? AND text = ?');
        $find->execute([$cartId, $line->itemId, $line->text]);
        $row = $find->fetch(PDO::FETCH_ASSOC);

        if (!is_array($row)) {
            return false;
        }

        $this->db->pdo()->prepare('UPDATE cart_lines SET quantity = LEAST(quantity + ?, ?) WHERE id = ?')
            ->execute([$line->quantity, $most, Rows::text($row, 'id')]);

        return true;
    }

    /**
     * @param string $id It's the new line's id as 16 bytes.
     * @param string $cartId It holds 16 bytes.
     * @param int $place It's the line's place among the lines that were sent. The first is 0.
     *
     * @throws UnknownItem
     */
    public function insert(string $id, string $cartId, CartLine $line, int $place): void
    {
        try {
            $this->db->pdo()->prepare(
                'INSERT INTO cart_lines (id, cart_id, item_id, text, quantity) VALUES (?, ?, ?, ?, ?)',
            )->execute([$id, $cartId, $line->itemId, $line->text, $line->quantity]);
        } catch (PDOException $e) {
            $info = $e->errorInfo ?? [];

            $names = (string) ($info[2] ?? '');

            if (($info[1] ?? null) === self::NO_SUCH_ROW && str_contains($names, 'cart_lines_item')) {
                throw new UnknownItem($place, $e);
            }

            throw $e;
        }
    }

    /**
     * @param string $id It holds 16 bytes.
     * @param string $userId It holds 16 bytes.
     * @return bool It says whether the account's cart holds the line.
     */
    public function holds(string $id, string $userId): bool
    {
        $statement = $this->db->pdo()->prepare(
            'SELECT cart_lines.id FROM cart_lines JOIN carts ON carts.id = cart_lines.cart_id'
            . ' WHERE cart_lines.id = ? AND carts.user_id = ?',
        );
        $statement->execute([$id, $userId]);

        return $statement->fetch() !== false;
    }

    /**
     * @param string $id It holds 16 bytes.
     * @param string $cartId It holds 16 bytes.
     */
    public function setQuantity(string $id, string $cartId, int $quantity): void
    {
        $this->db->pdo()->prepare('UPDATE cart_lines SET quantity = ? WHERE id = ? AND cart_id = ?')
            ->execute([$quantity, $id, $cartId]);
    }

    /**
     * @param string $id It holds 16 bytes.
     * @param string $cartId It holds 16 bytes.
     */
    public function remove(string $id, string $cartId): void
    {
        $this->db->pdo()->prepare('DELETE FROM cart_lines WHERE id = ? AND cart_id = ?')->execute([$id, $cartId]);
    }

    /**
     * This method takes a paid quantity out of the cart. A line with a higher quantity keeps the
     * rest.
     *
     * @param string $cartId It holds 16 bytes.
     * @param string $itemId It holds 16 bytes.
     */
    public function takeOut(string $cartId, string $itemId, string $text, int $quantity): void
    {
        $line = [$cartId, $itemId, $text, $quantity];
        $this->db->pdo()->prepare(
            'DELETE FROM cart_lines WHERE cart_id = ? AND item_id = ? AND text = ? AND quantity <= ?',
        )->execute($line);
        $this->db->pdo()->prepare(
            'UPDATE cart_lines SET quantity = quantity - ? WHERE cart_id = ? AND item_id = ? AND text = ?',
        )->execute([$quantity, $cartId, $itemId, $text]);
    }

    /**
     * @param array<mixed> $row
     * @return array{id: string, item: array{id: string, name: string, price_cents: int}, text: string, quantity: int}
     */
    private static function line(array $row): array
    {
        return [
            'id' => UuidV7::toText(Rows::text($row, 'id')),
            'item' => [
                'id' => UuidV7::toText(Rows::text($row, 'item_id')),
                'name' => Rows::text($row, 'name'),
                'price_cents' => Rows::number($row, 'price_cents'),
            ],
            'text' => Rows::text($row, 'text'),
            'quantity' => Rows::number($row, 'quantity'),
        ];
    }
}
