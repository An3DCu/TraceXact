<?php

declare(strict_types=1);

namespace TraceXact\Tests\Database;

use PDO;
use TraceXact\Data\Connection;
use TraceXact\Data\RefreshTokens;
use TraceXact\Security\RandomToken;
use TraceXact\Security\RefreshChains;
use TraceXact\Tests\Support\FakeClock;
use TraceXact\Time\SystemClock;

/**
 * Two PHP processes work on one chain at the same moment. MySQL can deadlock them. The children
 * use the system's clock. This test builds the chain with the same clock.
 */
final class ConcurrentChainsTest extends RouteTestCase
{
    /**
     * This is how many rounds each test here runs. In each round two children act on one chain at
     * the same moment.
     */
    private const ROUNDS = 8;

    public function testTwoLiveTokensOfOneChainAtOnceBothGetANewToken(): void
    {
        for ($round = 1; $round <= self::ROUNDS; $round++) {
            [$first, $second] = $this->twoLiveTokens();

            self::assertSame(['token', 'token'], $this->atOnce(['rotate', $first], ['rotate', $second]), "round {$round}");
        }
    }

    public function testASignOutAndARefreshOfOneChainAtOnceBothFinish(): void
    {
        for ($round = 1; $round <= self::ROUNDS; $round++) {
            [$first, $second] = $this->twoLiveTokens();

            $familyHex = $this->familyOf($first);

            [$signOut, $refresh] = $this->atOnce(['end', $first], ['rotate', $second]);

            self::assertSame('ended', $signOut, "round {$round}");
            self::assertContains($refresh, ['token', 'none'], "round {$round}");
            self::assertSame(0, self::number(
                "SELECT COUNT(*) FROM refresh_tokens WHERE family_id = UNHEX('{$familyHex}') AND revoked_at IS NULL",
            ), "round {$round}");
        }
    }

    public function testALiveTokenAndALateCopyAtOnceEndTheChain(): void
    {
        for ($round = 1; $round <= self::ROUNDS; $round++) {
            // The chain was made 11 seconds ago. Its first token was used at that moment too.
            $then = new FakeClock(gmdate('Y-m-d H:i:s', time() - 11));
            $db = new Connection(static fn(): PDO => self::db());
            $chains = new RefreshChains($db, new RefreshTokens($db), $then);
            $used = $chains->start($this->userId());
            $live = $chains->rotate($used);
            self::assertNotNull($live);

            $familyHex = $this->familyOf($used);

            [$copy, $refresh] = $this->atOnce(['rotate', $used], ['rotate', $live->token]);

            self::assertSame('none', $copy, "round {$round}");
            self::assertContains($refresh, ['token', 'none'], "round {$round}");
            self::assertSame(0, self::number(
                "SELECT COUNT(*) FROM refresh_tokens WHERE family_id = UNHEX('{$familyHex}') AND revoked_at IS NULL",
            ), "round {$round}");
        }
    }

    /**
     * This method makes a chain whose first token was used twice. Its two answers are both live.
     *
     * @return array{string, string}
     */
    private function twoLiveTokens(): array
    {
        $db = new Connection(static fn(): PDO => self::db());
        $chains = new RefreshChains($db, new RefreshTokens($db), new SystemClock());
        $first = $chains->start($this->userId());

        $a = $chains->rotate($first);
        $b = $chains->rotate($first);
        self::assertNotNull($a);
        self::assertNotNull($b);

        return [$a->token, $b->token];
    }

    private function familyOf(string $token): string
    {
        $statement = self::db()->prepare('SELECT HEX(family_id) FROM refresh_tokens WHERE token_hash = ?');
        $statement->execute([RandomToken::hash($token)]);
        $familyHex = $statement->fetchColumn();
        self::assertIsString($familyHex);

        return $familyHex;
    }

    private function userId(): string
    {
        if (self::number('SELECT COUNT(*) FROM users') === 0) {
            $this->register();
        }

        $statement = self::db()->query('SELECT id FROM users');
        self::assertNotFalse($statement);
        $id = $statement->fetchColumn();
        self::assertIsString($id);

        return $id;
    }

    /**
     * This method starts both children. It lets them connect. Then it has them act at one moment.
     *
     * @param array{string, string} $left
     * @param array{string, string} $right
     * @return array{string, string} It holds what each child printed.
     */
    private function atOnce(array $left, array $right): array
    {
        $moment = sprintf('%.3F', microtime(true) + 0.6);
        $userHex = bin2hex($this->userId());
        $children = [];

        foreach ([$left, $right] as [$action, $token]) {
            $process = proc_open(
                [PHP_BINARY, dirname(__DIR__) . '/Support/chain-worker.php', $action, $token, $userHex, $moment],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
            );
            self::assertIsResource($process);
            $children[] = [$process, $pipes];
        }

        $printed = [];
        // A child still running after 10 seconds is stopped. The test then fails on its output.
        $deadline = microtime(true) + 10;

        foreach ($children as [$process, $pipes]) {
            stream_set_blocking($pipes[1], false);
            $output = '';

            while (!feof($pipes[1]) && microtime(true) < $deadline) {
                $read = [$pipes[1]];
                $write = null;
                $except = null;

                if (stream_select($read, $write, $except, 0, 200_000) > 0) {
                    $output .= (string) fread($pipes[1], 8192);
                }
            }

            $printed[] = $output;

            if (proc_get_status($process)['running']) {
                proc_terminate($process);
            }

            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);
        }

        return [$printed[0], $printed[1]];
    }
}
