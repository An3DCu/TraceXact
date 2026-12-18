<?php

declare(strict_types=1);

namespace TraceXact\Data;

use PDO;
use PDOException;
use TraceXact\Ids\UuidV7;
use TraceXact\Services\PositionTaken;

/**
 * This class is one list the admin orders by position. It holds portfolio pieces or staff members.
 *
 * Its table has an id, a unique position and the text columns named here. The names come from
 * this code. No request ever sets a table or a column.
 */
final readonly class PositionedRecords
{
    private const DUPLICATE_KEY = 1062;

    /**
     * @param non-empty-list<string> $columns A record shows these text columns in this order.
     */
    private function __construct(
        private Connection $db,
        private string $table,
        private array $columns,
    ) {}

    public static function portfolio(Connection $db): self
    {
        return new self($db, 'portfolio_pieces', ['title', 'description']);
    }

    public static function team(Connection $db): self
    {
        return new self($db, 'staff_members', ['name', 'job', 'about']);
    }

    /**
     * @return list<array<string, string|int>> It holds each record's id, text columns and position.
     */
    public function all(): array
    {
        // A position is unique. The id only breaks a tie that can't happen.
        $rows = $this->db->pdo()->query("SELECT {$this->select()} FROM {$this->table} ORDER BY position, id");

        return array_values(array_map($this->record(...), $rows === false ? [] : $rows->fetchAll(PDO::FETCH_ASSOC)));
    }

    /**
     * @param string $id It holds 16 bytes.
     * @return ?array<string, string|int>
     */
    public function find(string $id): ?array
    {
        $statement = $this->db->pdo()->prepare("SELECT {$this->select()} FROM {$this->table} WHERE id = ?");
        $statement->execute([$id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->record($row) : null;
    }

    /**
     * @param array<string, string|int> $fields It holds the text columns and the position.
     * @return string It's the new record's id as 16 bytes.
     *
     * @throws PositionTaken
     */
    public function add(array $fields): string
    {
        $id = UuidV7::generate();
        $names = [...$this->columns, 'position'];
        $marks = implode(', ', array_fill(0, count($names) + 1, '?'));

        $this->write(
            "INSERT INTO {$this->table} (id, " . implode(', ', $names) . ") VALUES ({$marks})",
            [$id, ...$this->values($fields)],
        );

        return $id;
    }

    /**
     * @param string $id It holds 16 bytes.
     * @param array<string, string|int> $fields It holds the text columns and the position.
     *
     * @throws PositionTaken
     */
    public function change(string $id, array $fields): void
    {
        $set = implode(', ', array_map(static fn(string $name): string => "{$name} = ?", [...$this->columns, 'position']));

        $this->write("UPDATE {$this->table} SET {$set} WHERE id = ?", [...$this->values($fields), $id]);
    }

    /**
     * @param string $id It holds 16 bytes.
     * @return bool It says whether a record went.
     */
    public function remove(string $id): bool
    {
        $statement = $this->db->pdo()->prepare("DELETE FROM {$this->table} WHERE id = ?");
        $statement->execute([$id]);

        return $statement->rowCount() === 1;
    }

    /**
     * @param list<mixed> $values
     *
     * @throws PositionTaken
     */
    private function write(string $sql, array $values): void
    {
        try {
            $this->db->pdo()->prepare($sql)->execute($values);
        } catch (PDOException $e) {
            $info = $e->errorInfo ?? [];

            if (($info[1] ?? null) === self::DUPLICATE_KEY && str_contains((string) ($info[2] ?? ''), '_position')) {
                throw new PositionTaken('Another record holds that position.', 0, $e);
            }

            throw $e;
        }
    }

    /**
     * @param array<string, string|int> $fields
     * @return list<string|int>
     */
    private function values(array $fields): array
    {
        return array_map(static fn(string $name): string|int => $fields[$name], [...$this->columns, 'position']);
    }

    private function select(): string
    {
        return 'id, ' . implode(', ', $this->columns) . ', position';
    }

    /**
     * @param array<mixed> $row
     * @return array<string, string|int>
     */
    private function record(array $row): array
    {
        $record = ['id' => UuidV7::toText(Rows::text($row, 'id'))];

        foreach ($this->columns as $column) {
            $record[$column] = Rows::text($row, $column);
        }

        $record['position'] = Rows::number($row, 'position');

        return $record;
    }
}
