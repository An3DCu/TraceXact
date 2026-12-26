<?php

declare(strict_types=1);

namespace TraceXact\Tests\Database;

use TraceXact\Data\MigrationFailed;
use TraceXact\Data\Migrator;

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
        ], $names);
    }

    public function testASecondRunAppliesNothing(): void
    {
        self::assertSame([], (new Migrator(self::db(), self::migrations()))->migrate());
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
