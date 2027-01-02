<?php

declare(strict_types=1);

namespace TraceXact\Data;

use DateTimeImmutable;
use PDO;

/**
 * This class reads and writes the rate_limits table. The limiter calls these inside one
 * transaction.
 */
final readonly class RateLimitBuckets
{
    public function __construct(
        private Connection $db,
    ) {}

    /**
     * This method makes a row with no tries for each bucket that has none. A row that's there gets
     * locked.
     *
     * @param list<string> $buckets The buckets come sorted. Every caller locks rows in the same
     * order.
     */
    public function open(array $buckets, DateTimeImmutable $now): void
    {
        $statement = $this->db->pdo()->prepare(
            'INSERT INTO rate_limits (bucket, window_start, tries) VALUES (?, ?, 0)'
            . ' ON DUPLICATE KEY UPDATE tries = tries',
        );

        foreach ($buckets as $bucket) {
            $statement->execute([$bucket, Times::toSql($now)]);
        }
    }

    /**
     * @param list<string> $buckets
     * @return array<string, array{start: DateTimeImmutable, tries: int}>
     */
    public function lock(array $buckets): array
    {
        $marks = implode(', ', array_fill(0, count($buckets), '?'));
        $statement = $this->db->pdo()->prepare(
            "SELECT bucket, window_start, tries FROM rate_limits WHERE bucket IN ({$marks})"
            . ' ORDER BY bucket FOR UPDATE',
        );
        $statement->execute($buckets);

        $rows = [];

        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $bucket = $row['bucket'] ?? null;
            $start = $row['window_start'] ?? null;
            $tries = $row['tries'] ?? null;

            if (!is_string($bucket) || !is_string($start) || !is_int($tries)) {
                throw new \UnexpectedValueException('A rate_limits row came back in the wrong shape.');
            }

            $rows[$bucket] = ['start' => Times::fromSql($start), 'tries' => $tries];
        }

        return $rows;
    }

    public function save(string $bucket, DateTimeImmutable $start, int $tries): void
    {
        $this->db->pdo()->prepare('UPDATE rate_limits SET window_start = ?, tries = ? WHERE bucket = ?')
            ->execute([Times::toSql($start), $tries, $bucket]);
    }

    public function delete(string $bucket): void
    {
        $this->db->pdo()->prepare('DELETE FROM rate_limits WHERE bucket = ?')->execute([$bucket]);
    }

    /**
     * @return int It's the number of rows that went.
     */
    public function deleteStartedBefore(DateTimeImmutable $time): int
    {
        $statement = $this->db->pdo()->prepare('DELETE FROM rate_limits WHERE window_start < ?');
        $statement->execute([Times::toSql($time)]);

        return $statement->rowCount();
    }
}
