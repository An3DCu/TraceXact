<?php

declare(strict_types=1);

namespace TraceXact\Data;

use Closure;
use PDO;

/**
 * This class opens the database on first use. It hands the same connection to everything after.
 */
final class Connection
{
    private ?PDO $pdo = null;

    /**
     * @param Closure(): PDO $open
     */
    public function __construct(
        private readonly Closure $open,
    ) {}

    public function pdo(): PDO
    {
        return $this->pdo ??= ($this->open)();
    }

    /**
     * This method asks the database for the smallest answer it can give. A failure throws
     * PDOException.
     */
    public function ping(): void
    {
        $this->pdo()->query('SELECT 1');
    }

    /**
     * This method runs the work in one transaction. Any exception rolls it back. The exception then
     * goes on up.
     *
     * @template T
     * @param Closure(PDO): T $work
     * @return T
     */
    public function transaction(Closure $work): mixed
    {
        $pdo = $this->pdo();
        $pdo->beginTransaction();

        try {
            $result = $work($pdo);
            $pdo->commit();

            return $result;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $e;
        }
    }
}
