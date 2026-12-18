<?php

declare(strict_types=1);

/*
 * This script is one side of a two-process test. It connects to the test database. It waits for the
 * given moment. Then it swaps or ends a refresh token. It prints what happened. It never prints the
 * token.
 *
 * It takes four arguments. They are rotate or end, the token, the user's id in hex and the moment
 * as Unix seconds.
 */

use TraceXact\Config\DatabaseSettings;
use TraceXact\Data\Connection;
use TraceXact\Data\Database;
use TraceXact\Data\RefreshTokens;
use TraceXact\Security\RefreshChains;
use TraceXact\Time\SystemClock;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$arguments = array_values(array_filter(is_array($_SERVER['argv'] ?? null) ? $_SERVER['argv'] : [], is_string(...)));
[, $action, $token, $userHex, $moment] = $arguments + ['', '', '', '', '0'];
$settings = DatabaseSettings::fromEnvironment();

if ($settings->name !== 'tracexact_test') {
    fwrite(STDERR, "This only runs on tracexact_test.\n");
    exit(2);
}

$pdo = Database::connect($settings);
$db = new Connection(static fn(): PDO => $pdo);
$chains = new RefreshChains($db, new RefreshTokens($db), new SystemClock());
// A child that starts late acts at once.
if ((float) $moment > microtime(true)) {
    time_sleep_until((float) $moment);
}

try {
    if ($action === 'end') {
        $chains->end($token, (string) hex2bin($userHex));
        echo 'ended';
    } else {
        echo $chains->rotate($token) === null ? 'none' : 'token';
    }
} catch (PDOException $e) {
    echo 'error ' . ($e->errorInfo[1] ?? '?');
    exit(1);
}
