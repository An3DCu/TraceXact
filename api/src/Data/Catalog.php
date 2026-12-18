<?php

declare(strict_types=1);

namespace TraceXact\Data;

use PDO;
use TraceXact\Ids\UuidV7;

/**
 * This class reads and changes the nine catalog items. Items are never added or removed.
 */
final readonly class Catalog
{
    public function __construct(
        private Connection $db,
    ) {}

    /**
     * @return list<array{id: string, name: string, material: string, price_cents: int, description: string}>
     */
    public function all(): array
    {
        $rows = $this->db->pdo()->query(
            'SELECT id, name, material, price_cents, description FROM catalog_items ORDER BY position',
        );

        return array_values(array_map(self::item(...), $rows === false ? [] : $rows->fetchAll(PDO::FETCH_ASSOC)));
    }

    /**
     * @param string $id It holds 16 bytes.
     * @return ?array{id: string, name: string, material: string, price_cents: int, description: string}
     */
    public function find(string $id): ?array
    {
        $statement = $this->db->pdo()->prepare(
            'SELECT id, name, material, price_cents, description FROM catalog_items WHERE id = ?',
        );
        $statement->execute([$id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? self::item($row) : null;
    }

    /**
     * @param string $id It holds 16 bytes.
     * @param array{name: string, description: string, price_cents: int} $fields
     */
    public function change(string $id, array $fields): void
    {
        $this->db->pdo()->prepare(
            'UPDATE catalog_items SET name = ?, description = ?, price_cents = ? WHERE id = ?',
        )->execute([$fields['name'], $fields['description'], $fields['price_cents'], $id]);
    }

    /**
     * @param array<mixed> $row
     * @return array{id: string, name: string, material: string, price_cents: int, description: string}
     */
    private static function item(array $row): array
    {
        return [
            'id' => UuidV7::toText(Rows::text($row, 'id')),
            'name' => Rows::text($row, 'name'),
            'material' => Rows::text($row, 'material'),
            'price_cents' => Rows::number($row, 'price_cents'),
            'description' => Rows::text($row, 'description'),
        ];
    }
}
