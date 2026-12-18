<?php

declare(strict_types=1);

namespace TraceXact\Data;

/**
 * This class reads and changes the About page's text. The table holds one row.
 */
final readonly class About
{
    public function __construct(
        private Connection $db,
    ) {}

    public function text(): string
    {
        $result = $this->db->pdo()->query('SELECT text FROM about_text WHERE id = 1');

        return $result === false ? '' : (string) $result->fetchColumn();
    }

    public function change(string $text): void
    {
        $this->db->pdo()->prepare('UPDATE about_text SET text = ? WHERE id = 1')->execute([$text]);
    }
}
