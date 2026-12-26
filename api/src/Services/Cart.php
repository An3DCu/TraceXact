<?php

declare(strict_types=1);

namespace TraceXact\Services;

use Closure;
use TraceXact\Data\Carts;
use TraceXact\Data\Connection;
use TraceXact\Data\Deadlocks;
use TraceXact\Ids\UuidV7;

/**
 * This class reads and changes an account's cart. The cart stores no price. Every read works the
 * total out from the catalog's prices.
 *
 * Each change runs in one transaction that locks the cart first.
 */
final readonly class Cart
{
    public const DELIVERY_CENTS = 500;

    public function __construct(
        private Connection $db,
        private Carts $carts,
    ) {}

    /**
     * An empty cart costs nothing. Delivery is 0 then too.
     *
     * @param string $userId It holds 16 bytes.
     * @return array{
     *     lines: list<array{
     *         id: string,
     *         item: array{id: string, name: string, price_cents: int},
     *         text: string,
     *         quantity: int,
     *     }>,
     *     delivery_cents: int,
     *     total_cents: int,
     * }
     */
    public function read(string $userId): array
    {
        $lines = $this->carts->lines($userId);
        $delivery = $lines === [] ? 0 : self::DELIVERY_CENTS;
        $total = $delivery;

        foreach ($lines as $line) {
            $total += $line['item']['price_cents'] * $line['quantity'];
        }

        return ['lines' => $lines, 'delivery_cents' => $delivery, 'total_cents' => $total];
    }

    /**
     * This method adds a line. A line the cart already holds adds its quantity to that line.
     *
     * @param string $userId It holds 16 bytes.
     *
     * @throws CartFull
     * @throws UnknownItem
     */
    public function add(string $userId, CartLine $line): void
    {
        $this->change($userId, function (string $cartId) use ($line): void {
            $this->addLines($cartId, [$line]);
        });
    }

    /**
     * This method adds every line of a guest's cart or none of them. The answer to a move can get
     * lost. The app then sends the same move again. Its key shows that the lines are already here.
     *
     * @param string $userId It holds 16 bytes.
     *
     * @throws CartFull
     * @throws UnknownItem
     */
    public function move(string $userId, GuestMove $move): void
    {
        $this->change($userId, function (string $cartId) use ($move): void {
            if ($this->carts->movedLast($cartId, $move->key)) {
                return;
            }

            $this->addLines($cartId, $move->lines);
            $this->carts->keepMove($cartId, $move->key);
        });
    }

    /**
     * @param string $cartId It holds 16 bytes.
     * @param list<CartLine> $lines
     *
     * @throws CartFull
     * @throws UnknownItem
     */
    private function addLines(string $cartId, array $lines): void
    {
        // Ids made in one millisecond have no order of their own. Sorted ids keep the lines' order.
        $ids = array_map(static fn(): string => UuidV7::generate(), $lines);
        sort($ids, SORT_STRING);

        foreach ($lines as $place => $line) {
            if ($this->carts->addToMatch($cartId, $line, CartRules::QUANTITY_MAX)) {
                continue;
            }

            if ($this->carts->count($cartId) >= CartRules::LINES_MAX) {
                throw new CartFull('The cart has no room for another line.');
            }

            $this->carts->insert($ids[$place], $cartId, $line, $place);
        }
    }

    /**
     * @param string $userId It holds 16 bytes.
     * @param string $lineId It holds 16 bytes.
     * @return bool It says whether the account's cart holds the line.
     */
    public function setQuantity(string $userId, string $lineId, int $quantity): bool
    {
        return $this->change($userId, function (string $cartId) use ($userId, $lineId, $quantity): bool {
            if (!$this->carts->holds($lineId, $userId)) {
                return false;
            }

            $this->carts->setQuantity($lineId, $cartId, $quantity);

            return true;
        });
    }

    /**
     * @param string $userId It holds 16 bytes.
     * @param string $lineId It holds 16 bytes.
     * @return bool It says whether the account's cart held the line.
     */
    public function remove(string $userId, string $lineId): bool
    {
        return $this->change($userId, function (string $cartId) use ($userId, $lineId): bool {
            if (!$this->carts->holds($lineId, $userId)) {
                return false;
            }

            $this->carts->remove($lineId, $cartId);

            return true;
        });
    }

    /**
     * @template T
     * @param string $userId It holds 16 bytes.
     * @param Closure(string): T $work It gets the locked cart's id.
     * @return T
     */
    private function change(string $userId, Closure $work): mixed
    {
        return Deadlocks::retry(
            fn(): mixed => $this->db->transaction(fn(): mixed => $work($this->carts->lock($userId))),
        );
    }
}
