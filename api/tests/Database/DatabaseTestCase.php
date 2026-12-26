<?php

declare(strict_types=1);

namespace TraceXact\Tests\Database;

use PDO;
use PHPUnit\Framework\TestCase;
use TraceXact\Config\DatabaseSettings;
use TraceXact\Data\Database;
use TraceXact\Data\Migrator;

/**
 * This class runs tests against MySQL's test database. The first test in a run empties it and runs
 * every migration.
 */
abstract class DatabaseTestCase extends TestCase
{
    private static ?PDO $db = null;

    protected static function db(): PDO
    {
        if (self::$db === null) {
            $settings = DatabaseSettings::fromEnvironment();

            if ($settings->name !== 'tracexact_test') {
                self::fail('The database tests only run on tracexact_test.');
            }

            $db = Database::connect($settings);
            self::dropEveryTable($db);
            (new Migrator($db, self::migrations()))->migrate();
            self::$db = $db;
        }

        return self::$db;
    }

    protected function setUp(): void
    {
        $db = self::db();
        $db->exec('DELETE FROM refresh_tokens');
        $db->exec('DELETE FROM users');
        $db->exec('DELETE FROM rate_limits');

        // The shop's content goes back to the seed. An admin test's edits never reach the next
        // test.
        foreach (['catalog_items', 'portfolio_pieces', 'staff_members', 'about_text'] as $table) {
            $db->exec("DELETE FROM {$table}");
        }

        foreach (self::seed() as $insert) {
            $db->exec($insert);
        }
    }

    /**
     * This method returns the INSERT statements of migration 0004. The statement of migration 0007
     * follows them.
     *
     * @return list<string>
     */
    private static function seed(): array
    {
        $inserts = array_filter(
            self::statementsOf('0004_shop_content.sql'),
            static fn(string $statement): bool => str_starts_with($statement, 'INSERT'),
        );

        return [...array_values($inserts), ...self::statementsOf('0007_about_text.sql')];
    }

    /**
     * @return list<string>
     */
    protected static function statementsOf(string $migration): array
    {
        $sql = file_get_contents(self::migrations() . "/{$migration}");
        self::assertIsString($sql);

        return Migrator::statements($sql);
    }

    protected static function migrations(): string
    {
        return dirname(__DIR__, 2) . '/migrations';
    }

    /**
     * This method returns the first column of each row of a query.
     *
     * @return list<mixed>
     */
    protected static function column(string $sql, ?PDO $db = null): array
    {
        $result = ($db ?? self::db())->query($sql);
        self::assertNotFalse($result);

        return array_values($result->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * @return array<string, mixed>
     */
    protected static function row(string $sql): array
    {
        $result = self::db()->query($sql);
        self::assertNotFalse($result);
        $row = $result->fetch();
        self::assertIsArray($row);

        /** @var array<string, mixed> $row */
        return $row;
    }

    protected static function rowCount(string $table): int
    {
        return self::number("SELECT COUNT(*) FROM {$table}");
    }

    /**
     * This method returns a query's one number.
     */
    protected static function number(string $sql): int
    {
        $value = self::column($sql)[0] ?? null;
        self::assertIsNumeric($value);

        return (int) $value;
    }

    protected static function removeFolder(string $dir): void
    {
        foreach (glob($dir . '/*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($dir);
    }

    private static function dropEveryTable(PDO $db): void
    {
        $db->exec('SET FOREIGN_KEY_CHECKS = 0');

        foreach (self::column('SHOW TABLES', $db) as $table) {
            self::assertIsString($table);
            $db->exec('DROP TABLE `' . str_replace('`', '``', $table) . '`');
        }

        $db->exec('SET FOREIGN_KEY_CHECKS = 1');
    }
}
