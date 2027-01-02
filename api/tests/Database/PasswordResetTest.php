<?php

declare(strict_types=1);

namespace TraceXact\Tests\Database;

use DateTimeImmutable;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use TraceXact\Config\DatabaseSettings;
use TraceXact\Data\Times;
use TraceXact\Mail\MailFailed;
use TraceXact\Tests\Support\Answer;
use TraceXact\Tests\Support\ErrorLog;
use TraceXact\Tests\Support\FailingPdo;
use TraceXact\Tests\Support\HookedPdo;
use TraceXact\Tests\Support\Http;
use TraceXact\Time\Clock;

final class PasswordResetTest extends RouteTestCase
{
    private const DEAD = "This link doesn't work any more.";

    public function testALinkFromTheMailSetsANewPassword(): void
    {
        $this->register();

        $asked = $this->ask(' Casey@Example.test ');
        $token = $this->newestToken();
        $set = $this->set($token);
        $this->clock->advance(1);

        self::assertSame([204, ''], [$asked->status, $asked->body]);
        $mail = $this->mailer->sent[0];
        self::assertSame(['casey@example.test', 'Set a new password'], [$mail->to, $mail->subject]);
        self::assertSame(
            "Hello,\n\nSet your new password here. The link works once for 60 minutes.\n\n"
                . "http://localhost:8080/reset-password#{$token}\n\n"
                . "Someone asked for this link at TraceXact. Ignore this mail if that wasn't you."
                . " Your password stays as it is.\n\nTraceXact\nhttp://localhost:8080\n\n"
                . "TraceXact is a made-up shop for a portfolio project. Its checkout takes no money.\n",
            $mail->text,
        );
        self::assertSame([204, ''], [$set->status, $set->body]);
        self::assertSame(['tx_refresh' => '', 'tx_csrf' => ''], self::cookies($set));
        self::assertSame(401, $this->logIn('correct horse')->status);
        self::assertSame(200, $this->logIn('battery staple')->status);
    }

    public function testAnUnknownEmailGetsTheSameAnswerAndNoMail(): void
    {
        $this->register();

        $known = $this->ask('casey@example.test');
        $unknown = $this->ask('nobody@example.test');
        $spelled = $this->ask('cásey@example.test');

        self::assertEquals($known, $unknown);
        self::assertEquals($known, $spelled);
        self::assertCount(1, $this->mailer->sent);
        self::assertSame(1, self::rowCount('password_resets'));
    }

    public function testALinkWorksOnce(): void
    {
        $this->register();
        $this->ask();
        $token = $this->newestToken();
        self::assertSame(204, $this->set($token)->status);

        $again = $this->set($token, 'another horse');

        self::assertSame([400, self::DEAD], [$again->status, $again->json()['title']]);
        $this->clock->advance(1);
        self::assertSame(200, $this->logIn('battery staple')->status);
    }

    public function testALinkLastsUnder60Minutes(): void
    {
        $this->register();
        $this->ask();
        $this->clock->advance(3_600);
        self::assertSame(400, $this->set($this->newestToken())->status);

        $this->ask();
        $this->clock->advance(3_599.999);
        self::assertSame(204, $this->set($this->newestToken())->status);
    }

    public function testOnlyTheNewestLinkWorks(): void
    {
        $this->register();
        $this->ask();
        $first = $this->newestToken();
        $this->ask();
        $second = $this->newestToken();

        self::assertSame(400, $this->set($first)->status);
        self::assertSame(204, $this->set($second)->status);
    }

    public function testANewPasswordSignsOutEveryDeviceOfThisAccountOnly(): void
    {
        $laptop = $this->register();
        $phone = $this->logIn('correct horse');
        $other = $this->register('bea@example.test');
        $this->ask();
        $this->clock->advance(1);
        self::assertSame(200, $this->me($laptop)->status);

        self::assertSame(204, $this->set($this->newestToken())->status);

        foreach ([$laptop, $phone] as $device) {
            self::assertSame(401, $this->me($device)->status);
            self::assertSame(401, $this->refresh($device)->status);
        }

        self::assertSame(200, $this->me($other)->status);
        self::assertSame(200, $this->refresh($other)->status);
        $this->clock->advance(0.001);
        self::assertSame(200, $this->me($this->logIn('battery staple'))->status);
    }

    public function testASignInThatRunsAcrossTheChangeGets401(): void
    {
        $this->register();
        $before = self::rowCount('refresh_tokens');
        // The password changes between its check and the start of the chain.
        $change = static function (): void {
            self::db()->exec("UPDATE users SET password_changed_at = '2030-01-01 12:00:00.000'");
        };
        $settings = DatabaseSettings::fromEnvironment();

        $answer = Http::send(
            'POST',
            '/api/auth/login',
            ['Origin' => Http::ORIGIN, 'Content-Type' => 'application/json'],
            json_encode(['email' => 'casey@example.test', 'password' => 'correct horse'], JSON_THROW_ON_ERROR),
            static fn(): PDO => new HookedPdo($settings, 'FROM users WHERE id = ? FOR UPDATE', $change),
            clock: $this->clock,
        );

        self::assertSame(['Wrong email or password.', 401], [$answer->json()['title'], $answer->status]);
        self::assertSame($before, self::rowCount('refresh_tokens'));
    }

    public function testTheStaffAndTheAdminResetTheirsToo(): void
    {
        foreach (['staff', 'admin'] as $role) {
            $this->tokenFor($role);
            $email = self::column("SELECT email FROM users WHERE role = '{$role}'")[0];
            self::assertIsString($email);

            $this->ask($email);

            self::assertSame($email, $this->mailer->sent[count($this->mailer->sent) - 1]->to);
            self::assertSame(204, $this->set($this->newestToken())->status);
            self::assertSame([$role], self::column("SELECT role FROM users WHERE email = '{$email}'"));
        }
    }

    public function testAnOlderLinkOutlivesAFailedMail(): void
    {
        $this->register();
        $this->ask();
        $this->mailer->failure = MailFailed::noAnswer();

        ErrorLog::during(fn() => $this->ask());

        self::assertSame(204, $this->set($this->newestToken())->status);
    }

    public function testADeadlockOnANewLinkRunsAgain(): void
    {
        $this->register();
        $pdo = new FailingPdo(DatabaseSettings::fromEnvironment(), 'INSERT INTO password_resets', 1213, 2);

        $answer = Http::send(
            'POST',
            '/api/auth/forgot-password',
            ['Origin' => Http::ORIGIN, 'Content-Type' => 'application/json'],
            '{"email":"casey@example.test"}',
            static fn(): PDO => $pdo,
            clock: $this->clock,
            mailer: $this->mailer,
        );

        self::assertSame([204, 2], [$answer->status, $pdo->refused]);
        self::assertSame(204, $this->set($this->newestToken())->status);
    }

    public function testANewPasswordLiftsTheTriesOfItsEmailOnly(): void
    {
        $this->register();
        $this->register('bea@example.test');

        foreach (['casey@example.test', 'bea@example.test'] as $email) {
            for ($i = 1; $i <= 5; $i++) {
                self::assertSame(401, $this->logIn('wrong horse', $email)->status);
            }

            self::assertSame(429, $this->logIn('wrong horse', $email)->status);
        }

        $this->ask();
        $this->set($this->newestToken());
        $this->clock->advance(1);

        self::assertSame(200, $this->logIn('battery staple')->status);
        self::assertSame(429, $this->logIn('correct horse', 'bea@example.test')->status);
    }

    public function testAnAccessTokenCarriesTheTimeItsSignInBegan(): void
    {
        $cookies = self::cookies($this->register());
        // This clock moves with each look at it.
        $clock = new class implements Clock {
            private int $now = 1_893_499_260_000;

            public function now(): DateTimeImmutable
            {
                return Times::fromMilliseconds($this->now++);
            }
        };
        $send = static fn(string $path, array $headers, string $body): Answer => Http::send(
            'POST',
            $path,
            $headers,
            $body,
            static fn(): PDO => self::db(),
            clock: $clock,
            cookies: $cookies,
        );
        $fields = json_encode(['email' => 'casey@example.test', 'password' => 'correct horse'], JSON_THROW_ON_ERROR);

        foreach ([
            $send('/api/auth/login', ['Origin' => Http::ORIGIN, 'Content-Type' => 'application/json'], $fields),
            $send('/api/auth/refresh', self::fromPage($cookies), ''),
        ] as $answer) {
            self::assertSame(200, $answer->status);
            $part = explode('.', self::accessToken($answer))[1];
            $claims = json_decode((string) base64_decode(strtr($part, '-_', '+/'), true), true);
            self::assertIsArray($claims);
            $made = self::column('SELECT created_at FROM refresh_tokens ORDER BY created_at DESC LIMIT 1')[0];
            self::assertIsString($made);
            self::assertIsNumeric($claims['iat']);
            // The refresh token is made later. A new password in between ends both.
            self::assertLessThan(Times::toMilliseconds(Times::fromSql($made)), (int) round($claims['iat'] * 1000));
        }
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function deadTokens(): iterable
    {
        yield 'none' => [null];
        yield 'empty' => [''];
        yield 'a number' => [7];
        yield 'a list' => [['a']];
        yield 'cut off' => ['cut'];
        yield 'made up' => [str_repeat('a', 43)];
        yield 'a line break behind it' => [str_repeat('a', 43) . "\n"];
    }

    #[DataProvider('deadTokens')]
    public function testADeadLinkChangesNothing(mixed $token): void
    {
        $this->register();
        $this->ask();

        $answer = $this->post('/api/auth/reset-password', ['token' => $token, 'password' => 'battery staple']);

        self::assertSame(['type' => 'about:blank', 'title' => self::DEAD, 'status' => 400], $answer->json());
        self::assertSame(200, $this->logIn('correct horse')->status);
    }

    public function testAWrongPasswordIsNamedAndTheLinkStillWorks(): void
    {
        $this->register();
        $this->ask();
        $token = $this->newestToken();
        $details = [];

        foreach (['', 'short', str_repeat('a', 129)] as $password) {
            $answer = $this->set($token, $password);
            self::assertSame(400, $answer->status);
            $details[] = $answer->json()['problems'] ?? null;
        }

        self::assertSame([
            [['field' => 'password', 'code' => 'missing', 'detail' => 'Write a password.']],
            [['field' => 'password', 'code' => 'too_short', 'detail' => 'Use at least 8 characters.']],
            [['field' => 'password', 'code' => 'too_long', 'detail' => 'Use at most 128 characters.']],
        ], $details);
        self::assertSame(204, $this->set($token)->status);
    }

    public function testBothRoutesNeedTheShopsOriginAndNoOtherField(): void
    {
        foreach ([
            '/api/auth/forgot-password' => ['email' => 'casey@example.test'],
            '/api/auth/reset-password' => ['token' => 'cut', 'password' => 'battery staple'],
        ] as $path => $fields) {
            $foreign = $this->send(
                'POST',
                $path,
                ['Content-Type' => 'application/json', 'Origin' => 'https://other.example'],
                json_encode($fields, JSON_THROW_ON_ERROR),
            );
            self::assertSame(
                [403, "This request didn't come from the shop."],
                [$foreign->status, $foreign->json()['title']],
            );
            $answer = $this->post($path, $fields + ['role' => 'admin']);
            self::assertSame(400, $answer->status);
            self::assertSame(
                [['field' => 'role', 'code' => 'unknown', 'detail' => "This field isn't used here."]],
                $answer->json()['problems'],
            );
        }

        self::assertSame(400, $this->ask('casey')->status);
        self::assertSame([], $this->mailer->sent);
    }

    public function testAnEmailGetsThreeLinksAnHourKnownOrNot(): void
    {
        $this->register();

        foreach (['casey@example.test', 'nobody@example.test'] as $email) {
            $statuses = array_map(fn(int $try): int => $this->ask($email)->status, [1, 2, 3, 4]);
            self::assertSame([204, 204, 204, 429], $statuses);
        }

        self::assertCount(3, $this->mailer->sent);
        $this->clock->advance(3_600);
        self::assertSame(204, $this->ask()->status);
    }

    public function testAnAddressGetsTenTriesAnHourAtEachRoute(): void
    {
        for ($i = 1; $i <= 11; $i++) {
            $asked = $this->post('/api/auth/forgot-password', ['email' => "a{$i}@b.test"], address: '192.0.2.9');
            $set = $this->post(
                '/api/auth/reset-password',
                ['token' => 'cut', 'password' => 'battery staple'],
                address: '192.0.2.9',
            );
            self::assertSame($i <= 10 ? [204, 400] : [429, 429], [$asked->status, $set->status]);
        }
    }

    public function testAFailedMailStaysOutOfTheAnswerAndNamesNobodyInTheLog(): void
    {
        $this->register();
        $this->mailer->failure = MailFailed::refused();

        $logged = ErrorLog::during(fn() => self::assertSame(204, $this->ask()->status));

        self::assertStringContainsString('A reset mail failed. The mail server refused it.', $logged);
        self::assertStringNotContainsString('@', $logged);
        self::assertStringNotContainsString('#', $logged);
    }

    public function testTheDatabaseHoldsOnlyTheHashAndLosesItWithTheAccount(): void
    {
        $this->register();
        $this->ask();

        self::assertSame(
            [hash('sha256', $this->newestToken(), true)],
            self::column('SELECT token_hash FROM password_resets'),
        );
        self::db()->exec('DELETE FROM users');
        self::assertSame(0, self::rowCount('password_resets'));
    }

    private function ask(string $email = 'casey@example.test'): Answer
    {
        return $this->post('/api/auth/forgot-password', ['email' => $email]);
    }

    private function set(string $token, string $password = 'battery staple'): Answer
    {
        return $this->post('/api/auth/reset-password', ['token' => $token, 'password' => $password]);
    }

    private function logIn(string $password, string $email = 'casey@example.test'): Answer
    {
        return $this->post('/api/auth/login', ['email' => $email, 'password' => $password]);
    }

    private function me(Answer $signIn): Answer
    {
        return $this->asAccount('GET', '/api/me', self::accessToken($signIn));
    }

    private function refresh(Answer $signIn): Answer
    {
        $cookies = self::cookies($signIn);

        return $this->send(
            'POST',
            '/api/auth/refresh',
            self::fromPage($cookies),
            cookies: $cookies,
            address: $this->newAddress(),
        );
    }

    private function newestToken(): string
    {
        $mail = $this->mailer->sent[count($this->mailer->sent) - 1];
        $token = explode("\n", explode('#', $mail->text)[1])[0];
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/D', $token);

        return $token;
    }
}
