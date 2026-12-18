<?php

declare(strict_types=1);

namespace TraceXact\Tests\Database;

/**
 * This class runs bin/make-admin.php as its own process. It pipes the answers in.
 */
final class MakeAdminTest extends DatabaseTestCase
{
    public function testItMakesTheFirstAdmin(): void
    {
        [$code, $out, $err] = self::makeAdmin("Ada@Example.test\nAda Admin\nadmin horse\nadmin horse\n");

        self::assertSame(0, $code, $err);
        self::assertSame('Email: Name: Password: Password again: Admin ada@example.test is ready.' . "\n", $out);
        self::assertSame(
            ['email' => 'ada@example.test', 'name' => 'Ada Admin', 'role' => 'admin'],
            self::row('SELECT email, name, role FROM users'),
        );
    }

    public function testItRefusesWhenAnAdminExists(): void
    {
        self::makeAdmin("ada@example.test\nAda\nadmin horse\nadmin horse\n");

        [$code, $out, $err] = self::makeAdmin("bob@example.test\nBob\nadmin horse\nadmin horse\n");

        self::assertSame(1, $code);
        self::assertSame('', $out);
        self::assertSame("There's already an admin. Nothing changed.\n", $err);
        self::assertSame(1, self::rowCount('users'));
    }

    public function testTwoDifferentPasswordsChangeNothing(): void
    {
        [$code, , $err] = self::makeAdmin("ada@example.test\nAda\nadmin horse\nadmin house\n");

        self::assertSame(1, $code);
        self::assertSame("The two passwords don't match. Nothing changed.\n", $err);
        self::assertSame(0, self::rowCount('users'));
    }

    public function testThePasswordFollowsRegistersRules(): void
    {
        [$code, , $err] = self::makeAdmin("ada@example.test\nAda\nshort\nshort\n");

        self::assertSame(1, $code);
        self::assertSame("Check the password. Use at least 8 characters.\nNothing changed.\n", $err);
        self::assertSame(0, self::rowCount('users'));
    }

    /**
     * @return array{int, string, string} It holds the exit code, what the script printed and the
     * script's errors.
     */
    private static function makeAdmin(string $input): array
    {
        $process = proc_open(
            [PHP_BINARY, dirname(__DIR__, 2) . '/bin/make-admin.php'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        self::assertIsResource($process);

        fwrite($pipes[0], $input);
        fclose($pipes[0]);
        $out = (string) stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $out, $err];
    }
}
