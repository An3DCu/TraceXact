<?php

declare(strict_types=1);

// This script makes the first admin account. It refuses when an admin exists.
// You run it in the API container with docker compose exec api php bin/make-admin.php.

require __DIR__ . '/../vendor/autoload.php';

use TraceXact\Services\AccountRules;
use TraceXact\Services\Accounts;
use TraceXact\Services\EmailTaken;
use TraceXact\Services\User;
use TraceXact\Config\ConfigError;
use TraceXact\Config\DatabaseSettings;
use TraceXact\Data\Connection;
use TraceXact\Data\Database;
use TraceXact\Data\RefreshTokens;
use TraceXact\Data\Users;
use TraceXact\Http\Refusal;
use TraceXact\Security\RefreshChains;
use TraceXact\Time\SystemClock;

function stop(string $message): never
{
    fwrite(STDERR, $message . "\n");
    exit(1);
}

function ask(string $prompt, bool $hidden = false): string
{
    echo $prompt;
    // The terminal stops showing what's typed. A password piped in shows nowhere anyway.
    $terminal = $hidden && stream_isatty(STDIN);

    if ($terminal) {
        shell_exec('stty -echo');
    }

    $line = fgets(STDIN);

    if ($terminal) {
        shell_exec('stty echo');
        echo "\n";
    }

    if ($line === false) {
        stop('No answer came in. Nothing changed.');
    }

    return rtrim($line, "\r\n");
}

try {
    $db = new Connection(static fn(): PDO => Database::connect(DatabaseSettings::fromEnvironment()));
    $users = new Users($db);

    if ($users->adminExists()) {
        stop("There's already an admin. Nothing changed.");
    }

    $email = ask('Email: ');
    $name = ask('Name: ');
    $password = ask('Password: ', true);

    if (!hash_equals($password, ask('Password again: ', true))) {
        stop("The two passwords don't match. Nothing changed.");
    }

    $account = AccountRules::newAccount(['email' => $email, 'password' => $password, 'name' => $name]);
    $chains = new RefreshChains($db, new RefreshTokens($db), new SystemClock());
    (new Accounts($db, $users, $chains))->create($account, User::ADMIN);

    echo "Admin {$account->email} is ready.\n";
} catch (Refusal $refusal) {
    foreach ($refusal->problems as $problem) {
        fwrite(STDERR, "Check the {$problem['field']}. {$problem['detail']}\n");
    }

    stop('Nothing changed.');
} catch (EmailTaken) {
    stop("That email can't be used. Nothing changed.");
} catch (ConfigError|PDOException $e) {
    stop($e->getMessage());
}
