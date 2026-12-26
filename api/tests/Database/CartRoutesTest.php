<?php

declare(strict_types=1);

namespace TraceXact\Tests\Database;

use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use TraceXact\Config\DatabaseSettings;
use TraceXact\Data\Carts;
use TraceXact\Data\Connection;
use TraceXact\Data\Database;
use TraceXact\Ids\UuidV7;
use TraceXact\Services\Cart;
use TraceXact\Services\CartLine;
use TraceXact\Tests\Support\Answer;
use TraceXact\Tests\Support\FailingPdo;

final class CartRoutesTest extends RouteTestCase
{
    /** These ids and prices come from the seed. */
    private const COASTER = '01a27b6f-ed01-7e3b-b15b-842ca7b32ff6';
    private const PLAQUE = '01a27b6f-ed10-7399-ba7d-340329c2d7a1';
    private const MOVE = '0c6b8f2e-3d14-4a57-9e08-5b7f1a2c9d63';

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->token = $this->tokenFor('customer');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function everyRoute(): iterable
    {
        yield 'read' => ['GET', '/api/cart'];
        yield 'add' => ['POST', '/api/cart/lines'];
        yield 'change' => ['PATCH', '/api/cart/lines/' . self::COASTER];
        yield 'remove' => ['DELETE', '/api/cart/lines/' . self::COASTER];
        yield 'merge' => ['POST', '/api/cart/merge'];
    }

    #[DataProvider('everyRoute')]
    public function testEveryRouteNeedsASignIn(string $method, string $path): void
    {
        $answer = $this->send($method, $path, ['Content-Type' => 'application/json'], '{}');

        self::assertSame(401, $answer->status);
        self::assertSame(0, self::rowCount('carts'));
    }

    #[DataProvider('everyRoute')]
    public function testOnlyTheShopsPagesChangeACart(string $method, string $path): void
    {
        foreach (['another site' => 'https://other.test', 'no Origin' => ''] as $origin) {
            $answer = $this->asAccount($method, $path, $this->token, [], ['Origin' => $origin]);

            if ($method === 'GET') {
                self::assertSame(200, $answer->status);
            } else {
                self::assertSame(
                    [403, "This request didn't come from the shop."],
                    [$answer->status, $answer->json()['title']],
                );
            }
        }
    }

    public function testACartStartsEmptyAndCostsNothing(): void
    {
        $answer = $this->asAccount('GET', '/api/cart', $this->token);

        self::assertSame(200, $answer->status);
        self::assertSame(['lines' => [], 'delivery_cents' => 0, 'total_cents' => 0], $answer->json());
        self::assertSame(0, self::rowCount('carts'));
    }

    public function testAnAddedLineComesBackWithItsItemAndTheTotal(): void
    {
        $this->add('Happy 30', 3);
        $answer = $this->add('  Room   4 ', 1, self::PLAQUE);

        self::assertSame(200, $answer->status);
        $cart = $answer->json();
        $lines = self::lines($answer);
        self::assertSame(['id', 'item', 'text', 'quantity'], array_keys($lines[0]));
        self::assertSame(['id' => self::COASTER, 'name' => 'Coaster', 'price_cents' => 1200], $lines[0]['item']);
        self::assertSame([['Happy 30', 3], ['Room 4', 1]], self::textsAndQuantities($answer));
        // 3 * 1,200 + 1 * 3,900 = 7,500. Delivery adds 500.
        self::assertSame([500, 8_000], [$cart['delivery_cents'], $cart['total_cents']]);
        self::assertSame($cart, $this->asAccount('GET', '/api/cart', $this->token)->json());
    }

    public function testAnAccountHasOneCart(): void
    {
        $this->add('One');
        $this->add('Two');

        self::assertSame(1, self::rowCount('carts'));
        self::assertSame(2, self::rowCount('cart_lines'));
    }

    public function testTheCartShowsTodaysPriceAndName(): void
    {
        $this->add('Happy 30', 2);
        self::db()->exec("UPDATE catalog_items SET price_cents = 1300, name = 'Round coaster' WHERE name = 'Coaster'");

        $answer = $this->asAccount('GET', '/api/cart', $this->token);

        self::assertSame(
            ['id' => self::COASTER, 'name' => 'Round coaster', 'price_cents' => 1300],
            self::lines($answer)[0]['item'],
        );
        // 2 * 1,300 + 500 = 3,100.
        self::assertSame(3_100, $answer->json()['total_cents']);
    }

    public function testNoCartTableHoldsAPrice(): void
    {
        self::assertSame([], self::column(
            "SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE()"
            . " AND table_name IN ('carts', 'cart_lines') AND column_name LIKE '%cents%'",
        ));
    }

    public function testAPriceInTheBodyIsRefused(): void
    {
        $answer = $this->asAccount('POST', '/api/cart/lines', $this->token, [
            'item_id' => self::COASTER, 'text' => 'Happy 30', 'quantity' => 1, 'price_cents' => 1,
        ]);

        self::assertSame(400, $answer->status);
        self::assertSame(0, self::rowCount('cart_lines'));
    }

    public function testTheSameItemAndTextAddsUpAndStopsAt10(): void
    {
        $this->add('Happy 30', 3);
        self::assertSame([['Happy 30', 5]], self::textsAndQuantities($this->add('Happy 30', 2)));
        self::assertSame([['Happy 30', 10]], self::textsAndQuantities($this->add('Happy 30', 6)));
    }

    public function testAnotherTextOrItemIsAnotherLine(): void
    {
        foreach (['Happy', 'HAPPY', 'Háppy'] as $text) {
            $this->add($text);
        }

        self::assertSame(
            [['Happy', 1], ['HAPPY', 1], ['Háppy', 1], ['Happy', 1]],
            self::textsAndQuantities($this->add('Happy', 1, self::PLAQUE)),
        );
    }

    public function testAnUnknownItemGetsItsLine(): void
    {
        $answer = $this->add('Happy 30', 1, '01a27b6f-ed01-7e3b-b15b-000000000000');

        self::assertSame(400, $answer->status);
        self::assertSame(
            [['field' => 'item_id', 'code' => 'invalid', 'detail' => 'Pick an item from the catalog.']],
            $answer->json()['problems'],
        );
        self::assertSame(0, self::rowCount('cart_lines'));
    }

    public function testA21stLineIsRefusedAndAMatchStillAddsUp(): void
    {
        $this->fill(20);

        $answer = $this->add('One too many');

        self::assertSame([400, 'Your cart is full.'], [$answer->status, $answer->json()['title']]);
        self::assertArrayNotHasKey('problems', $answer->json());
        self::assertSame(20, self::rowCount('cart_lines'));
        self::assertSame(200, $this->add('Line 7', 2)->status);
        self::assertSame(3, self::number("SELECT quantity FROM cart_lines WHERE text = 'Line 7'"));
    }

    public function testAQuantityChangesAndTheSameOneAgainIsFine(): void
    {
        $id = self::lines($this->add('Happy 30', 3))[0]['id'];

        foreach ([7, 7] as $quantity) {
            $answer = $this->asAccount('PATCH', "/api/cart/lines/{$id}", $this->token, ['quantity' => $quantity]);

            self::assertSame(200, $answer->status);
            self::assertSame([['Happy 30', 7]], self::textsAndQuantities($answer));
        }

        self::assertSame(
            400,
            $this->asAccount('PATCH', "/api/cart/lines/{$id}", $this->token, ['quantity' => 11])->status,
        );
        self::assertSame(
            400,
            $this->asAccount('PATCH', "/api/cart/lines/{$id}", $this->token, ['quantity' => 1, 'text' => 'B'])->status,
        );
        self::assertSame(7, self::number('SELECT quantity FROM cart_lines'));
    }

    public function testARemovedLineIsGone(): void
    {
        $id = self::lines($this->add('Happy 30'))[0]['id'];
        $this->add('Room 4');

        $answer = $this->asAccount('DELETE', "/api/cart/lines/{$id}", $this->token);

        self::assertSame(200, $answer->status);
        self::assertSame([['Room 4', 1]], self::textsAndQuantities($answer));
        self::assertSame(404, $this->asAccount('DELETE', "/api/cart/lines/{$id}", $this->token)->status);
    }

    public function testAnotherAccountsLineGets404AndStays(): void
    {
        $id = self::lines($this->add('Happy 30', 3))[0]['id'];

        foreach (['customer', 'staff', 'admin'] as $role) {
            $other = $this->tokenFor($role);
            $this->asAccount(
                'POST',
                '/api/cart/lines',
                $other,
                ['item_id' => self::COASTER, 'text' => $role, 'quantity' => 1],
            );

            self::assertSame(
                404,
                $this->asAccount('PATCH', "/api/cart/lines/{$id}", $other, ['quantity' => 1])->status,
            );
            self::assertSame(404, $this->asAccount('DELETE', "/api/cart/lines/{$id}", $other)->status);
            self::assertSame([[$role, 1]], self::textsAndQuantities($this->asAccount('GET', '/api/cart', $other)));
        }

        self::assertSame(
            [['Happy 30', 3]],
            self::textsAndQuantities($this->asAccount('GET', '/api/cart', $this->token)),
        );
    }

    public function testAMalformedLineIdGets404(): void
    {
        self::assertSame(
            404,
            $this->asAccount('PATCH', '/api/cart/lines/one', $this->token, ['quantity' => 1])->status,
        );
        self::assertSame(404, $this->asAccount('DELETE', '/api/cart/lines/one', $this->token)->status);
    }

    public function testAGuestsLinesMoveInTheirOrderAndMatchesAddUp(): void
    {
        $this->add('Happy 30', 8);

        $answer = $this->merge([
            [self::COASTER, 'Happy 30', 5],
            [self::PLAQUE, 'Room 4', 2],
            [self::COASTER, 'Third', 1],
            [self::COASTER, 'Fourth', 1],
            [self::PLAQUE, 'Room 4', 1],
        ]);

        self::assertSame(200, $answer->status);
        self::assertSame(
            [['Happy 30', 10], ['Room 4', 3], ['Third', 1], ['Fourth', 1]],
            self::textsAndQuantities($answer),
        );
    }

    public function testGuestLinesThatDontFitMoveNothing(): void
    {
        $this->fill(19);

        $answer = $this->merge([[self::COASTER, 'Line 3', 1], [self::PLAQUE, 'A', 1], [self::PLAQUE, 'B', 1]]);

        self::assertSame([400, "Those lines don't fit in your cart."], [$answer->status, $answer->json()['title']]);
        self::assertSame(19, self::rowCount('cart_lines'));
        self::assertSame(1, self::number("SELECT quantity FROM cart_lines WHERE text = 'Line 3'"));
        self::assertSame(200, $this->merge([[self::COASTER, 'Line 3', 1], [self::PLAQUE, 'A', 1]])->status);
    }

    public function testAMoveSentTwiceCountsOnce(): void
    {
        $lines = [[self::COASTER, 'Happy 30', 2]];
        self::assertSame(200, $this->merge($lines, self::MOVE)->status);

        $again = $this->merge($lines, self::MOVE);

        self::assertSame(200, $again->status);
        self::assertSame([['Happy 30', 2]], self::textsAndQuantities($again));
        self::assertSame([['Happy 30', 4]], self::textsAndQuantities($this->merge($lines)));
    }

    public function testAnotherDevicesMoveDoesntMakeALateRetryCountTwice(): void
    {
        $laptop = [[self::COASTER, 'Happy 30', 2]];
        $this->merge($laptop, self::MOVE);
        $this->merge([[self::PLAQUE, 'Room 4', 1]]);

        $again = $this->merge($laptop, self::MOVE);

        self::assertSame(200, $again->status);
        self::assertSame([['Happy 30', 2], ['Room 4', 1]], self::textsAndQuantities($again));
    }

    public function testARefusedMoveCanUseItsKeyAgain(): void
    {
        $this->fill(20);
        self::assertSame(400, $this->merge([[self::PLAQUE, 'New', 1]], self::MOVE)->status);
        self::db()->exec("DELETE FROM cart_lines WHERE text = 'Line 1'");

        self::assertSame(200, $this->merge([[self::PLAQUE, 'New', 1]], self::MOVE)->status);
        self::assertSame(1, self::number("SELECT COUNT(*) FROM cart_lines WHERE text = 'New'"));
    }

    public function testOneAccountsKeyDoesntStopAnother(): void
    {
        $lines = [[self::COASTER, 'Happy 30', 2]];
        $this->merge($lines, self::MOVE);
        $this->token = $this->tokenFor('customer');

        self::assertSame([['Happy 30', 2]], self::textsAndQuantities($this->merge($lines, self::MOVE)));
    }

    public function testAnUnknownItemInAGuestCartMovesNothing(): void
    {
        $answer = $this->merge([[self::COASTER, 'One', 1], ['01a27b6f-ed01-7e3b-b15b-000000000000', 'Two', 1]]);

        self::assertSame(400, $answer->status);
        self::assertSame(
            [['field' => 'lines.1.item_id', 'code' => 'invalid', 'detail' => 'Pick an item from the catalog.']],
            $answer->json()['problems'],
        );
        self::assertSame(0, self::rowCount('cart_lines'));
    }

    public function testTheLargestGuestCartFitsTheBodyLimit(): void
    {
        // ế takes 3 bytes. Each line's 30 differ only at the end.
        $lines = array_map(
            static fn(int $n): array => [self::COASTER, str_repeat('ế', 28) . sprintf('%02d', $n), 10],
            range(1, 20),
        );

        self::assertSame(200, $this->merge($lines)->status);
        self::assertSame(20, self::rowCount('cart_lines'));
    }

    public function testAChangeWaitsForAnotherChangeToTheSameCart(): void
    {
        $this->add('Happy 30');
        $userId = self::column('SELECT user_id FROM carts')[0];
        self::assertIsString($userId);
        $second = Database::connect(DatabaseSettings::fromEnvironment());
        $second->exec('SET innodb_lock_wait_timeout = 1');
        $carts = new Carts(new Connection(static fn(): PDO => self::db()));
        self::db()->beginTransaction();

        try {
            $carts->lock($userId);
            self::cart($second)->add($userId, new CartLine(UuidV7::fromText(self::COASTER), 'Later', 1));
            self::fail('The second change ran while the first held the cart.');
        } catch (PDOException $e) {
            // 1205 is MySQL's error number for a lock that waited too long.
            self::assertSame(1205, $e->errorInfo[1] ?? null);
        } finally {
            self::db()->rollBack();
        }

        self::assertSame(1, self::rowCount('cart_lines'));
    }

    public function testAChangeThatMeetsTwoDeadlocksCountsOnce(): void
    {
        $this->add('Happy 30', 2);
        $userId = self::column('SELECT user_id FROM carts')[0];
        self::assertIsString($userId);
        $pdo = new FailingPdo(DatabaseSettings::fromEnvironment(), 'UPDATE cart_lines SET quantity', 1213, 2);

        self::cart($pdo)->add($userId, new CartLine(UuidV7::fromText(self::COASTER), 'Happy 30', 3));

        self::assertSame(2, $pdo->refused);
        self::assertSame(5, self::number('SELECT quantity FROM cart_lines'));
    }

    private static function cart(PDO $pdo): Cart
    {
        $db = new Connection(static fn(): PDO => $pdo);

        return new Cart($db, new Carts($db));
    }

    private function add(string $text, int $quantity = 1, string $itemId = self::COASTER): Answer
    {
        return $this->asAccount(
            'POST',
            '/api/cart/lines',
            $this->token,
            ['item_id' => $itemId, 'text' => $text, 'quantity' => $quantity],
        );
    }

    /**
     * @param list<array{string, string, int}> $lines Each holds an item's id, a text and a quantity.
     */
    private function merge(array $lines, ?string $key = null): Answer
    {
        return $this->asAccount('POST', '/api/cart/merge', $this->token, [
            'key' => $key ?? UuidV7::toText(UuidV7::generate()),
            'lines' => array_map(
                static fn(array $line): array => ['item_id' => $line[0], 'text' => $line[1], 'quantity' => $line[2]],
                $lines,
            ),
        ]);
    }

    private function fill(int $count): void
    {
        $lines = array_map(static fn(int $n): array => [self::COASTER, "Line {$n}", 1], range(1, $count));
        self::assertSame(200, $this->merge($lines)->status);
    }

    /**
     * @return list<array{id: string, item: array<string, mixed>, text: string, quantity: int}>
     */
    private static function lines(Answer $answer): array
    {
        $lines = $answer->json()['lines'] ?? null;
        self::assertIsArray($lines);

        /** @var list<array{id: string, item: array<string, mixed>, text: string, quantity: int}> $lines */
        return $lines;
    }

    /**
     * @return list<array{string, int}>
     */
    private static function textsAndQuantities(Answer $answer): array
    {
        return array_map(static fn(array $line): array => [$line['text'], $line['quantity']], self::lines($answer));
    }
}
