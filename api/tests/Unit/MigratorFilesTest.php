<?php

declare(strict_types=1);

namespace TraceXact\Tests\Unit;

use PDO;
use PHPUnit\Framework\TestCase;
use TraceXact\Data\Migrator;

final class MigratorFilesTest extends TestCase
{
    public function testStatementsSplitAtASemicolonThatEndsALine(): void
    {
        $sql = "-- The table.\nCREATE TABLE a (\n  x INT\n);\n-- A row; with a semicolon in a comment.\n"
            . "INSERT INTO a VALUES (1);\n";

        self::assertSame(
            ["CREATE TABLE a (\n  x INT\n)", 'INSERT INTO a VALUES (1)'],
            Migrator::statements($sql),
        );
    }

    public function testASemicolonInsideALineStaysInItsStatement(): void
    {
        self::assertSame(
            ["INSERT INTO a VALUES ('x;y')"],
            Migrator::statements("INSERT INTO a VALUES ('x;y');\n"),
        );
    }

    public function testWindowsLineEndingsSplitTheSameWay(): void
    {
        self::assertSame(['SELECT 1', 'SELECT 2'], Migrator::statements("SELECT 1;\r\nSELECT 2;\r\n"));
    }

    public function testOnlyNumberedSqlFilesRunInNameOrder(): void
    {
        $dir = sys_get_temp_dir() . '/migrations-' . bin2hex(random_bytes(4));
        mkdir($dir);

        foreach (['0002_b.sql', '0001_a.sql', 'notes.txt', '1_short.sql', '0003_Capital.sql'] as $name) {
            touch($dir . '/' . $name);
        }

        try {
            $migrator = new Migrator($this->createStub(PDO::class), $dir);
            self::assertSame(['0001_a.sql', '0002_b.sql'], $migrator->files());
        } finally {
            foreach (glob($dir . '/*') ?: [] as $file) {
                unlink($file);
            }

            rmdir($dir);
        }
    }

    public function testTheRealMigrationsAreNumberedInOrder(): void
    {
        $migrator = new Migrator($this->createStub(PDO::class), dirname(__DIR__, 2) . '/migrations');

        self::assertSame(
            [
                '0001_users.sql',
                '0002_refresh_tokens.sql',
                '0003_rate_limits.sql',
                '0004_shop_content.sql',
                '0005_shop.sql',
                '0006_cart_moves.sql',
                '0007_about_text.sql',
                '0008_order_steps.sql',
                '0009_former_staff.sql',
                '0010_password_resets.sql',
            ],
            $migrator->files(),
        );
    }
}
