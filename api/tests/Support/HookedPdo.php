<?php

declare(strict_types=1);

namespace TraceXact\Tests\Support;

use Closure;
use PDO;
use PDOStatement;
use TraceXact\Config\DatabaseSettings;

/**
 * This class is a connection to the test database. It runs a piece of work right before the first
 * statement that ends a certain way.
 */
final class HookedPdo extends PDO
{
    /**
     * @param ?Closure(): void $work
     */
    public function __construct(
        DatabaseSettings $settings,
        private readonly string $statementEnd,
        private ?Closure $work,
    ) {
        parent::__construct(
            sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                $settings->host,
                $settings->port,
                $settings->name,
            ),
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
        $work = $this->work;

        if ($work !== null && str_ends_with($query, $this->statementEnd)) {
            $this->work = null;
            $work();
        }

        return parent::prepare($query, $options);
    }
}
