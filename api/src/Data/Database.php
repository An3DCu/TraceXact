<?php

declare(strict_types=1);

namespace TraceXact\Data;

use PDO;
use Pdo\Mysql;
use TraceXact\Config\DatabaseSettings;

/**
 * This class opens the one connection a request uses.
 */
final class Database
{
    /** Strict modes turn a bad value into an error instead of a silent change. */
    private const SESSION = "SET time_zone = '+00:00', "
        . "sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,"
        . "ERROR_FOR_DIVISION_BY_ZERO,ONLY_FULL_GROUP_BY'";

    public static function connect(DatabaseSettings $settings): PDO
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $settings->host,
            $settings->port,
            $settings->name,
        );

        return new PDO($dsn, $settings->user, $settings->password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT => 3,
            Mysql::ATTR_INIT_COMMAND => self::SESSION,
        ]);
    }
}
