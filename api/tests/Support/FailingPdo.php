<?php

declare(strict_types=1);

namespace TraceXact\Tests\Support;

use PDO;
use PDOException;
use PDOStatement;
use TraceXact\Config\DatabaseSettings;

/**
 * This class is a connection to the test database. It fails one kind of statement a set number of
 * times.
 */
final class FailingPdo extends PDO
{
    /** It holds how many statements the connection has refused so far. */
    public int $refused = 0;

    public function __construct(
        DatabaseSettings $settings,
        private readonly string $statementStart,
        private readonly int $errorNumber,
        private int $failuresLeft,
    ) {
        parent::__construct(
            sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $settings->host, $settings->port, $settings->name),
            $settings->user,
            $settings->password,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false],
        );
        $this->exec("SET time_zone = '+00:00'");
    }

    /**
     * @param array<int, mixed> $options
     */
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($this->failuresLeft > 0 && str_starts_with($query, $this->statementStart)) {
            $this->failuresLeft--;
            $this->refused++;
            $error = new PDOException("SQLSTATE[HY000]: General error: {$this->errorNumber}");
            $error->errorInfo = ['HY000', $this->errorNumber, 'A test refused this statement.'];

            throw $error;
        }

        return parent::prepare($query, $options);
    }
}
