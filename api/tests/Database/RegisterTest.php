<?php

declare(strict_types=1);

namespace TraceXact\Tests\Database;

final class RegisterTest extends RouteTestCase
{
    public function testRegisterMakesACustomerAndSignsIn(): void
    {
        $answer = $this->register();

        self::assertSame(201, $answer->status);
        self::assertSame('application/json', $answer->header('Content-Type'));
        self::assertSame('no-store', $answer->header('Cache-Control'));
        self::assertSame(900, $answer->json()['expires_in']);
        self::assertSame(
            ['email' => 'casey@example.test', 'name' => 'Casey Demo', 'role' => 'customer'],
            self::row('SELECT email, name, role FROM users'),
        );
    }

    public function testBothCookiesComeWithTheirRules(): void
    {
        $lines = $this->register()->headers['Set-Cookie'] ?? null;
        self::assertIsArray($lines);

        self::assertCount(2, $lines);
        self::assertMatchesRegularExpression(
            '/^tx_refresh=[A-Za-z0-9_-]{43}; Max-Age=2592000; Path=\/api\/auth; HttpOnly; SameSite=Strict$/',
            $lines[0],
        );
        self::assertMatchesRegularExpression(
            '/^tx_csrf=[A-Za-z0-9_-]{43}; Max-Age=2592000; Path=\/; SameSite=Strict$/',
            $lines[1],
        );
    }

    public function testTheAccessTokenOpensMe(): void
    {
        $token = self::accessToken($this->register());

        $me = $this->send('GET', '/api/me', ['Authorization' => "Bearer {$token}"]);

        self::assertSame(200, $me->status);
        self::assertSame('casey@example.test', $me->json()['email']);
        self::assertSame('customer', $me->json()['role']);
    }

    public function testThePasswordIsStoredOnlyAsAnArgon2idHash(): void
    {
        $this->register(password: 'correct horse');

        $hash = self::row('SELECT password_hash FROM users')['password_hash'];
        self::assertIsString($hash);

        self::assertStringStartsWith('$argon2id$v=19$m=19456,t=2,p=1$', $hash);
        self::assertStringNotContainsString('correct horse', $hash);
        self::assertTrue(password_verify('correct horse', $hash));
    }

    public function testARoleInTheBodyIsRefusedAndNothingIsStored(): void
    {
        // A role taken from the body would let anyone sign up as admin this way.
        $answer = $this->post('/api/auth/register', [
            'email' => 'mallory@example.test',
            'password' => 'correct horse',
            'name' => 'Mallory',
            'role' => 'admin',
        ]);

        self::assertSame(400, $answer->status);
        self::assertSame(
            [['field' => 'role', 'code' => 'unknown', 'detail' => "This field isn't used here."]],
            $answer->json()['problems'],
        );
        self::assertSame(0, self::rowCount('users'));
    }

    public function testATakenEmailInOtherCapitalsGets409(): void
    {
        $this->register('casey@example.test');

        $answer = $this->register('  CASEY@example.TEST ');

        self::assertSame(409, $answer->status);
        self::assertSame(
            ['type' => 'about:blank', 'title' => "That email can't be used.", 'status' => 409],
            $answer->json(),
        );
        self::assertSame(1, self::rowCount('users'));
        self::assertNull($answer->header('Set-Cookie'));
    }

    public function testAnAccentedSpellingOfATakenEmailIsTakenToo(): void
    {
        // MySQL's unique key compares emails without accents.
        $this->register('casey@example.test');

        self::assertSame(409, $this->register('cásey@example.test')->status);
    }

    public function testNoAnswerRepeatsThePassword(): void
    {
        $answer = $this->register(password: 'short1');

        self::assertSame(400, $answer->status);
        self::assertStringNotContainsString('short1', $answer->body);
    }

    public function testAWrongFieldStoresNothing(): void
    {
        $this->register(email: 'not-an-email');

        self::assertSame(0, self::rowCount('users'));
    }
}
