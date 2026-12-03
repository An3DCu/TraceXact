<?php

declare(strict_types=1);

// Makes the first admin account. It refuses when an admin exists.
// Run it in the API container with docker compose exec api php bin/make-admin.php.

require __DIR__ . '/../vendor/autoload.php';

use TraceXact\Accounts\AccountRules;
use TraceXact\Accounts\Accounts;
use TraceXact\Accounts\EmailTaken;
use TraceXact\Accounts\User;
use TraceXact\Config\ConfigError;
use TraceXact\Config\DatabaseSettings;
use TraceXact\Data\Connection;
use TraceXact\Data\Database;
use TraceXact\Data\Users;
use TraceXact\Http\Refusal;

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
    $users = new Users(new Connection(static fn(): PDO => Database::connect(DatabaseSettings::fromEnvironment())));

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
    (new Accounts($users))->create($account, User::ADMIN);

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
