<?php

declare(strict_types=1);

namespace TraceXact\Tests\Database;

use TraceXact\Data\MigrationFailed;
use TraceXact\Data\Migrator;
use TraceXact\Ids\UuidV7;

final class MigrationsTest extends DatabaseTestCase
{
    public function testEveryMigrationIsRecordedOnce(): void
    {
        $names = self::column('SELECT name FROM schema_migrations ORDER BY name');

        self::assertSame([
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
        ], $names);
    }

    public function testASecondRunAppliesNothing(): void
    {
        self::assertSame([], (new Migrator(self::db(), self::migrations()))->migrate());
    }

    public function testTheMovesMigrationKeepsAKeyStoredBeforeIt(): void
    {
        $db = self::db();
        $user = UuidV7::generate();
        $move = UuidV7::generate();
        $statements = self::statementsOf('0006_cart_moves.sql');

        try {
            // The carts table goes back to what 0005 made.
            $db->exec('DROP TABLE cart_moves');
            $db->exec('ALTER TABLE carts ADD COLUMN last_move BINARY(16) NULL');
            $db->prepare('INSERT INTO users (id, email, name, password_hash) VALUES (?, ?, ?, ?)')
                ->execute([$user, 'casey@example.test', 'Casey Demo', 'not a hash']);
            $db->prepare('INSERT INTO carts (id, user_id, last_move) VALUES (?, ?, ?)')
                ->execute([UuidV7::generate(), $user, $move]);
            array_map($db->exec(...), $statements);

            self::assertSame([$move], self::column('SELECT move_id FROM cart_moves'));
            self::assertNotContains('last_move', self::column('SHOW COLUMNS FROM carts'));
        } finally {
            // A failure halfway leaves the old column. The next tests need the new tables.
            if (in_array('last_move', self::column('SHOW COLUMNS FROM carts'), true)) {
                $db->exec('DROP TABLE IF EXISTS cart_moves');
                $db->exec('ALTER TABLE carts DROP COLUMN last_move');
                $db->exec($statements[0]);
            }
        }
    }

    public function testTheAboutMigrationKeepsATextTheAdminChanged(): void
    {
        $db = self::db();
        $db->exec("UPDATE about_text SET text = 'My own words.'");
        array_map($db->exec(...), self::statementsOf('0007_about_text.sql'));

        self::assertSame(['My own words.'], self::column('SELECT text FROM about_text'));
    }

    public function testAFailedMigrationStopsAndNamesItsFile(): void
    {
        $dir = sys_get_temp_dir() . '/migrations-' . bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents($dir . '/9001_probe_ok.sql', "CREATE TABLE probe_ok (id INT);\n");
        file_put_contents($dir . '/9002_probe_bad.sql', "CREATE TABLE probe_bad (id NOT_A_TYPE);\n");
        file_put_contents($dir . '/9003_probe_after.sql', "CREATE TABLE probe_after (id INT);\n");
        $db = self::db();

        try {
            (new Migrator($db, $dir))->migrate();
            self::fail('A broken migration ran without an error.');
        } catch (MigrationFailed $e) {
            self::assertStringStartsWith('Migration 9002_probe_bad.sql failed.', $e->getMessage());

            $recorded = self::column("SELECT name FROM schema_migrations WHERE name LIKE '900%'");
            self::assertSame(['9001_probe_ok.sql'], $recorded);
            self::assertFalse(self::tableExists('probe_after'));
        } finally {
            $db->exec("DELETE FROM schema_migrations WHERE name LIKE '900%'");
            $db->exec('DROP TABLE IF EXISTS probe_ok, probe_bad, probe_after');
            self::removeFolder($dir);
        }
    }

    private static function tableExists(string $name): bool
    {
        $query = self::db()->prepare(
            'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
        );
        $query->execute([$name]);

        return (int) $query->fetchColumn() === 1;
    }
}
