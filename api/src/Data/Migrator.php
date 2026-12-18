<?php

declare(strict_types=1);

namespace TraceXact\Data;

use PDO;
use PDOException;

/**
 * This class runs the numbered SQL files in migrations/ once each. It runs them in order.
 *
 * Each file that runs gets a row in schema_migrations. A file whose name doesn't fit
 * the pattern is never run. Statements in a file end with a semicolon at the end of a line.
 */
final class Migrator
{
    public const PATTERN = '/^[0-9]{4}_[a-z0-9_]+\.sql$/';

    private const LOCK = 'tracexact.migrations';

    public function __construct(
        private readonly PDO $db,
        private readonly string $directory,
    ) {}

    /**
     * This method applies every file that hasn't run yet.
     *
     * @param ?callable(string): void $applied It's called with each file name once it has run.
     * @return list<string> It lists the files applied this time.
     */
    public function migrate(?callable $applied = null): array
    {
        $this->db->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations ('
            . ' name VARCHAR(255) NOT NULL PRIMARY KEY,'
            . ' applied_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3)'
            . ') ENGINE = InnoDB DEFAULT CHARSET = utf8mb4',
        );

        // Two runners at once would apply a file twice. MySQL's named lock keeps one waiting.
        $this->acquireLock();

        try {
            $done = $this->applied();
            $ran = [];

            foreach ($this->files() as $name) {
                if (in_array($name, $done, true)) {
                    continue;
                }

                $this->apply($name);
                $ran[] = $name;

                if ($applied !== null) {
                    $applied($name);
                }
            }

            return $ran;
        } finally {
            $this->db->query("SELECT RELEASE_LOCK('" . self::LOCK . "')");
        }
    }

    /**
     * This method returns the migration files in name order.
     *
     * @return list<string>
     */
    public function files(): array
    {
        $names = scandir($this->directory);

        if ($names === false) {
            throw new MigrationFailed("The folder {$this->directory} can't be read.");
        }

        $files = array_values(array_filter(
            $names,
            static fn(string $name): bool => preg_match(self::PATTERN, $name) === 1,
        ));
        sort($files, SORT_STRING);

        return $files;
    }

    /**
     * This method splits a file into statements at each semicolon that ends a line.
     *
     * @return list<string>
     */
    public static function statements(string $sql): array
    {
        $lines = preg_split('/\R/', $sql);
        $kept = [];

        foreach ($lines === false ? [] : $lines as $line) {
            if (str_starts_with(ltrim($line), '--')) {
                continue;
            }

            $kept[] = $line;
        }

        $parts = preg_split('/;\s*$/m', implode("\n", $kept));
        $statements = [];

        foreach ($parts === false ? [] : $parts as $part) {
            $statement = trim($part);

            if ($statement !== '') {
                $statements[] = $statement;
            }
        }

        return $statements;
    }

    /**
     * @return list<string>
     */
    private function applied(): array
    {
        $names = [];

        foreach ($this->db->query('SELECT name FROM schema_migrations') ?: [] as $row) {
            if (is_array($row) && is_string($row['name'] ?? null)) {
                $names[] = $row['name'];
            }
        }

        return $names;
    }

    private function apply(string $name): void
    {
        $sql = file_get_contents($this->directory . '/' . $name);

        if ($sql === false) {
            throw new MigrationFailed("Migration {$name} can't be read.");
        }

        try {
            foreach (self::statements($sql) as $statement) {
                $this->db->exec($statement);
            }

            $record = $this->db->prepare('INSERT INTO schema_migrations (name) VALUES (?)');
            $record->execute([$name]);
        } catch (PDOException $e) {
            throw new MigrationFailed("Migration {$name} failed. {$e->getMessage()}", 0, $e);
        }
    }

    private function acquireLock(): void
    {
        $result = $this->db->query("SELECT GET_LOCK('" . self::LOCK . "', 30)");

        if ($result === false || (string) $result->fetchColumn() !== '1') {
            throw new MigrationFailed('Another runner held the migration lock for 30 seconds.');
        }
    }
}
