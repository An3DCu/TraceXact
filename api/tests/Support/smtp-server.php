<?php

declare(strict_types=1);

// This script is a mail server for one connection. SMTP_TEST says how it behaves. It prints
// its port first. Then it prints what it was told.
//
// ok      It takes the mail.
// refuse  It takes no recipient.
// closed  It turns everyone away in its greeting.
// silent  It never says a word.
// mute    It greets and never says another word.
// late    It takes the mail's text and never says so.

$how = (string) getenv('SMTP_TEST');
$server = stream_socket_server('tcp://127.0.0.1:0');

if ($server === false) {
    exit(1);
}

$name = (string) stream_socket_get_name($server, false);
echo substr($name, (int) strrpos($name, ':') + 1), "\n";
$client = stream_socket_accept($server, 10);

if ($client === false) {
    exit(1);
}

if ($how === 'silent') {
    // The other side hangs up first.
    fgets($client);
    exit(0);
}

fwrite($client, $how === 'closed' ? "554 not today\r\n" : "220 test\r\n");
$isBody = false;

while (($line = fgets($client)) !== false) {
    echo $line;

    if ($isBody) {
        if ($line === ".\r\n") {
            $isBody = false;

            if ($how !== 'late') {
                fwrite($client, "250 taken\r\n");
            }
        }

        continue;
    }

    if ($how === 'mute') {
        continue;
    }

    $word = strtoupper(substr($line, 0, 4));
    $isBody = $word === 'DATA';
    fwrite($client, match (true) {
        $word === 'DATA' => "354 go on\r\n",
        $word === 'QUIT' => "221 bye\r\n",
        $word === 'RCPT' && $how === 'refuse' => "550 no such person\r\n",
        default => "250 fine\r\n",
    });
}
