<?php

declare(strict_types=1);

namespace TraceXact\Tests\Database;

use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use TraceXact\Ids\UuidV7;

/**
 * The content tables refuse what the routes refuse. A bug in a route can't store a bad row.
 */
final class ContentTablesTest extends DatabaseTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedRows(): iterable
    {
        yield 'a price of 0' => ["UPDATE catalog_items SET price_cents = 0 WHERE position = 1"];
        yield 'a price of 100,001' => ["UPDATE catalog_items SET price_cents = 100001 WHERE position = 1"];
        yield 'a fourth material' => ["UPDATE catalog_items SET material = 'stone' WHERE position = 1"];
        yield 'two items in one position' => ["UPDATE catalog_items SET position = 2 WHERE position = 1"];
        yield 'two staff in one position' => ["UPDATE staff_members SET position = 2 WHERE position = 1"];
        yield 'a staff position of 0' => ["UPDATE staff_members SET position = 0 WHERE position = 1"];
        yield 'a staff position of 1000' => ["UPDATE staff_members SET position = 1000 WHERE position = 1"];
        yield 'a second about row' => ["INSERT INTO about_text (id, text) VALUES (2, 'More.')"];
        yield 'a 41-character item name' => ["UPDATE catalog_items SET name = REPEAT('a', 41) WHERE position = 1"];
    }

    #[DataProvider('refusedRows')]
    public function testTheTableRefusesIt(string $sql): void
    {
        $this->expectException(PDOException::class);

        self::db()->exec($sql);
    }

    public function testTwoPortfolioPiecesCantShareAPosition(): void
    {
        $add = self::db()->prepare('INSERT INTO portfolio_pieces (id, position, title, description) VALUES (?, ?, ?, ?)');
        $add->execute([UuidV7::generate(), 1, 'Sign', '']);

        $this->expectException(PDOException::class);
        $this->expectExceptionMessageMatches('/portfolio_pieces_position/');

        $add->execute([UuidV7::generate(), 1, 'Plate', '']);
    }

    public function testAPortfolioPositionOutside1To999IsRefused(): void
    {
        $add = self::db()->prepare('INSERT INTO portfolio_pieces (id, position, title, description) VALUES (?, ?, ?, ?)');

        foreach ([0, 1000] as $position) {
            try {
                $add->execute([UuidV7::generate(), $position, 'Sign', '']);
                self::fail("Position {$position} was stored.");
            } catch (PDOException) {
            }
        }

        self::assertSame(0, self::rowCount('portfolio_pieces'));
    }

    public function testA40CharacterNameWithFourByteCharactersFits(): void
    {
        self::db()->exec("UPDATE catalog_items SET name = REPEAT(_utf8mb4 X'F09F9880', 40) WHERE position = 1");

        self::assertSame(40, self::number('SELECT CHAR_LENGTH(name) FROM catalog_items WHERE position = 1'));
    }
}
