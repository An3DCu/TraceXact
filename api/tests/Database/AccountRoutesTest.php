<?php

declare(strict_types=1);

namespace TraceXact\Tests\Database;

use TraceXact\Ids\UuidV7;
use TraceXact\Security\Passwords;
use TraceXact\Tests\Support\Answer;
use TraceXact\Tests\Support\Http;

final class AccountRoutesTest extends RouteTestCase
{
    public function testEachAccountSeesOnlyItself(): void
    {
        $casey = self::accessToken($this->register('casey@example.test', name: 'Casey Demo'));
        $robin = self::accessToken($this->register('robin@example.test', name: 'Robin Demo'));

        $caseyMe = $this->me($casey)->json();
        $robinMe = $this->me($robin)->json();

        self::assertSame(['id', 'email', 'name', 'role'], array_keys($caseyMe));
        self::assertSame(['casey@example.test', 'Casey Demo'], [$caseyMe['email'], $caseyMe['name']]);
        self::assertSame(['robin@example.test', 'Robin Demo'], [$robinMe['email'], $robinMe['name']]);
    }

    public function testMeTakesNoId(): void
    {
        $casey = self::accessToken($this->register('casey@example.test'));
        $robinId = $this->register('robin@example.test');
        $robin = $this->me(self::accessToken($robinId))->json()['id'];
        self::assertIsString($robin);

        // Another account's id in the path is a route that doesn't exist.
        $answer = $this->send('GET', "/api/me/{$robin}", ['Authorization' => "Bearer {$casey}"]);

        self::assertSame(404, $answer->status);
    }

    public function testTheSchemeNameWorksInAnyCase(): void
    {
        $token = self::accessToken($this->register());

        foreach (['bearer', 'BEARER', 'bEaReR'] as $scheme) {
            $answer = $this->send('GET', '/api/me', ['Authorization' => "{$scheme} {$token}"]);

            self::assertSame(200, $answer->status, $scheme);
        }
    }

    public function testTheRoleComesFromTheDatabaseOnEveryRequest(): void
    {
        $token = self::accessToken($this->register());
        self::db()->exec("UPDATE users SET role = 'staff'");

        self::assertSame('staff', $this->me($token)->json()['role']);
    }

    public function testADeletedAccountsTokenStopsAtOnce(): void
    {
        $token = self::accessToken($this->register());
        self::db()->exec('DELETE FROM users');

        $answer = $this->me($token);

        self::assertSame(401, $answer->status);
        self::assertSame('Sign in first.', $answer->json()['title']);
    }

    public function testSignedInARouteThatDoesNotExistIs404(): void
    {
        $token = self::accessToken($this->register());

        $answer = $this->send('GET', '/api/nothing', ['Authorization' => "Bearer {$token}"]);

        self::assertSame(404, $answer->status);
        self::assertSame(
            ['type' => 'about:blank', 'title' => "There's nothing here.", 'status' => 404],
            $answer->json(),
        );
    }

    public function testSignedInAWrongMethodIs405WithAllow(): void
    {
        $token = self::accessToken($this->register());

        $answer = $this->send('DELETE', '/api/me', ['Authorization' => "Bearer {$token}"]);

        self::assertSame(405, $answer->status);
        // Flight answers HEAD and OPTIONS for every GET route by itself.
        self::assertSame('GET, HEAD, OPTIONS', $answer->header('Allow'));
        self::assertSame("This address doesn't take that method.", $answer->json()['title']);
    }

    public function testAnExpiredAccessTokenGets401(): void
    {
        $token = self::accessToken($this->register());
        $this->clock->advance(900);

        self::assertSame(401, $this->me($token)->status);
    }

    public function testAnAdminMakesAStaffAccount(): void
    {
        $admin = $this->admin();

        $answer = $this->addStaff($admin, [
            'email' => 'Sam@Example.test',
            'password' => 'staff horse',
            'name' => 'Sam',
        ]);

        self::assertSame(201, $answer->status);
        self::assertSame('sam@example.test', $answer->json()['email']);
        self::assertSame('staff', $answer->json()['role']);
        self::assertNull($answer->header('Set-Cookie'));
        self::assertSame(['staff'], self::column("SELECT role FROM users WHERE email = 'sam@example.test'"));
    }

    public function testCustomersAndStaffCannotMakeStaff(): void
    {
        $customer = self::accessToken($this->register('casey@example.test'));
        $staff = self::accessToken($this->register('sam@example.test'));
        self::db()->exec("UPDATE users SET role = 'staff' WHERE email = 'sam@example.test'");

        foreach ([$customer, $staff] as $token) {
            $answer = $this->addStaff($token, [
                'email' => 'new@example.test',
                'password' => 'staff horse',
                'name' => 'New',
            ]);

            self::assertSame(403, $answer->status);
            self::assertSame("Your account can't do that.", $answer->json()['title']);
        }

        self::assertSame(0, self::rowCount("users WHERE email = 'new@example.test'"));
    }

    public function testNoRequestCanMakeAnAdmin(): void
    {
        $answer = $this->addStaff($this->admin(), [
            'email' => 'new@example.test',
            'password' => 'staff horse',
            'name' => 'New',
            'role' => 'admin',
        ]);

        self::assertSame(400, $answer->status);
        self::assertSame(1, self::rowCount("users WHERE role = 'admin'"));
    }

    public function testATakenStaffEmailGets409(): void
    {
        $this->register('casey@example.test');

        $answer = $this->addStaff($this->admin(), [
            'email' => 'casey@example.test',
            'password' => 'staff horse',
            'name' => 'Sam',
        ]);

        self::assertSame(409, $answer->status);
    }

    private function admin(): string
    {
        $id = UuidV7::generate();
        self::db()->prepare("INSERT INTO users (id, email, name, password_hash, role) VALUES (?, ?, 'Ada', ?, 'admin')")
            ->execute([$id, 'ada@example.test', Passwords::hash('admin horse')]);

        return self::accessToken($this->post('/api/auth/login', [
            'email' => 'ada@example.test',
            'password' => 'admin horse',
        ]));
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function addStaff(string $token, array $fields): Answer
    {
        return $this->send(
            'POST',
            '/api/admin/staff',
            ['Content-Type' => 'application/json', 'Origin' => Http::ORIGIN, 'Authorization' => "Bearer {$token}"],
            json_encode($fields, JSON_THROW_ON_ERROR),
        );
    }

    private function me(string $token): Answer
    {
        return $this->send('GET', '/api/me', ['Authorization' => "Bearer {$token}"]);
    }
}
