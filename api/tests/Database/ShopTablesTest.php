<?php

declare(strict_types=1);

namespace TraceXact\Tests\Database;

use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use TraceXact\Ids\UuidV7;

/**
 * The cart and order tables refuse a bad row on their own. A bug in a route can't store one.
 */
final class ShopTablesTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $user = UuidV7::generate();
        $cart = UuidV7::generate();
        $order = UuidV7::generate();
        $item = self::column('SELECT id FROM catalog_items WHERE position = 1')[0];
        $this->insert(
            'INSERT INTO users (id, email, name, password_hash) VALUES (?, ?, ?, ?)',
            [$user, 'casey@example.test', 'Casey Demo', 'not a hash'],
        );
        $this->insert('INSERT INTO carts (id, user_id) VALUES (?, ?)', [$cart, $user]);
        $this->insert('INSERT INTO cart_moves (cart_id, move_id) VALUES (?, ?)', [$cart, UuidV7::generate()]);
        $this->insert(
            'INSERT INTO cart_lines (id, cart_id, item_id, text, quantity) VALUES (?, ?, ?, ?, ?)',
            [UuidV7::generate(), $cart, $item, 'Happy', 1],
        );
        $this->insert(
            'INSERT INTO orders (id, user_id, provider, session_id, delivery_cents, total_cents,'
            . ' name, street, postal_code, city, country, phone, expires_at)'
            . " VALUES (?, ?, 'mock', 'one', 500, 1700, 'Casey Demo', '1 Test Street',"
            . " '00000', 'Testville', 'Testland', '+1 555 0100', '2030-01-01 12:30:00')",
            [$order, $user],
        );
        $this->insert(
            'INSERT INTO order_lines (id, order_id, item_id, item_name, text, quantity, price_cents)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?)',
            [UuidV7::generate(), $order, $item, 'Coaster', 'Happy', 1, 1200],
        );
        $this->insert(
            "INSERT INTO mock_sessions (id, order_id, expires_at) VALUES (?, ?, '2030-01-01 12:30:00')",
            [UuidV7::generate(), $order],
        );
        self::db()->exec('DELETE FROM handled_events');
        self::db()->exec("INSERT INTO handled_events (provider, event_id) VALUES ('mock', 'evt_one')");
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedRows(): iterable
    {
        yield 'a second cart' => ['INSERT INTO carts (id, user_id) SELECT UUID_TO_BIN(UUID()), user_id FROM carts'];
        yield 'the same line twice' => [
            'INSERT INTO cart_lines (id, cart_id, item_id, text, quantity)'
            . ' SELECT UUID_TO_BIN(UUID()), cart_id, item_id, text, 2 FROM cart_lines',
        ];
        yield 'a quantity of 0' => ['UPDATE cart_lines SET quantity = 0'];
        yield 'a quantity of 11' => ['UPDATE cart_lines SET quantity = 11'];
        yield 'an empty text' => ["UPDATE cart_lines SET text = ''"];
        yield 'a 31-character text' => ["UPDATE cart_lines SET text = REPEAT('a', 31)"];
        yield 'a line for an unknown item' => ['UPDATE cart_lines SET item_id = UUID_TO_BIN(UUID())'];
        yield 'a fifth status' => ["UPDATE orders SET status = 'lost'"];
        yield 'a third provider' => ["UPDATE orders SET provider = 'cash'"];
        yield 'a total that is only delivery' => ['UPDATE orders SET total_cents = 500'];
        yield 'an ordered quantity of 11' => ['UPDATE order_lines SET quantity = 11'];
        yield 'an ordered price of 0' => ['UPDATE order_lines SET price_cents = 0'];
        yield 'a second mock session for an order' => [
            'INSERT INTO mock_sessions (id, order_id, expires_at)'
            . ' SELECT UUID_TO_BIN(UUID()), order_id, expires_at FROM mock_sessions',
        ];
        yield 'the same event twice' => ["INSERT INTO handled_events (provider, event_id) VALUES ('mock', 'evt_one')"];
    }

    #[DataProvider('refusedRows')]
    public function testTheTableRefusesIt(string $sql): void
    {
        $this->expectException(PDOException::class);

        self::db()->exec($sql);
    }

    public function testOneEventIdFromEachProviderFits(): void
    {
        self::db()->exec(
            "INSERT INTO handled_events (provider, event_id) VALUES ('stripe', 'evt_one'), ('mock', 'EVT_ONE')",
        );

        self::assertSame(3, self::rowCount('handled_events'));
    }

    public function testANewOrderIsPending(): void
    {
        self::assertSame(['status' => 'pending', 'paid_at' => null], self::row('SELECT status, paid_at FROM orders'));
    }

    public function testDeletingAUserDeletesTheirCartAndOrders(): void
    {
        self::db()->exec('DELETE FROM users');

        foreach (['carts', 'cart_lines', 'cart_moves', 'orders', 'order_lines', 'mock_sessions'] as $table) {
            self::assertSame(0, self::rowCount($table), $table);
        }
    }

    /**
     * @param list<mixed> $values
     */
    private function insert(string $sql, array $values): void
    {
        self::db()->prepare($sql)->execute($values);
    }
}
