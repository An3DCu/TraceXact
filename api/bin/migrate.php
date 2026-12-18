<?php

declare(strict_types=1);

// This script applies the migrations that haven't run yet.
// The container runs this before PHP-FPM starts.

require __DIR__ . '/../vendor/autoload.php';

use TraceXact\Config\ConfigError;
use TraceXact\Config\DatabaseSettings;
use TraceXact\Data\Database;
use TraceXact\Data\MigrationFailed;
use TraceXact\Data\Migrator;

try {
    $migrator = new Migrator(Database::connect(DatabaseSettings::fromEnvironment()), __DIR__ . '/../migrations');
    $ran = $migrator->migrate(static function (string $name): void {
        echo "Migration {$name} applied.\n";
    });

    if ($ran === []) {
        echo "Nothing to apply.\n";
    }
} catch (ConfigError|MigrationFailed|PDOException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
