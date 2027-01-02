<?php

declare(strict_types=1);

namespace TraceXact\Tests\Database;

use PHPUnit\Framework\Attributes\DataProvider;
use TraceXact\Ids\UuidV7;
use TraceXact\Tests\Support\Answer;
use TraceXact\Tests\Support\Http;

final class PeopleRoutesTest extends PaymentTestCase
{
    private string $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->tokenFor('admin');
    }

    public function testEveryAdminRouteInTheSpecRefusesAVisitorACustomerAndTheStaff(): void
    {
        $routes = self::routesInTheSpec('/api/admin/');
        self::assertContains(['DELETE', '/api/admin/staff/{id}'], $routes);
        self::assertContains(['GET', '/api/admin/staff'], $routes);
        $tokens = [$this->token, $this->tokenFor('staff')];

        foreach ($routes as [$method, $path]) {
            $path = str_replace('{id}', self::COASTER, $path);
            $json = ['Content-Type' => 'application/json', 'Origin' => Http::ORIGIN];
            self::assertSame(401, $this->send($method, $path, $json, '{}')->status, $path);

            foreach ($tokens as $token) {
                $answer = $this->asAccount($method, $path, $token, $method === 'GET' ? null : []);
                self::assertSame(
                    [403, "Your account can't do that."],
                    [$answer->status, $answer->json()['title']],
                    "{$method} {$path}",
                );
            }
        }
    }

    public function testAWriteNeedsTheShopsOriginAndAReadNeedsNone(): void
    {
        $other = ['Origin' => 'https://other.example'];

        foreach ([['POST', ''], ['POST', '/former'], ['DELETE', '/' . self::COASTER]] as [$method, $end]) {
            $answer = $this->asAccount($method, "/api/admin/staff{$end}", $this->admin, [], $other);
            self::assertSame(
                [403, "This request didn't come from the shop."],
                [$answer->status, $answer->json()['title']],
            );
        }

        // A browser sends none with a read from the shop's own page.
        foreach (['/api/admin/staff', '/api/staff/orders'] as $path) {
            self::assertSame(200, $this->send('GET', $path, ['Authorization' => "Bearer {$this->admin}"])->status);
        }
    }

    public function testTheListHoldsTheStaffByName(): void
    {
        $this->addStaff('zoe@example.test', 'Ana Demo');
        $this->addStaff('ana@example.test', 'Sam Demo');
        $this->addStaff('bea@example.test', 'Ana Demo');

        $items = $this->asAccount('GET', '/api/admin/staff', $this->admin)->json()['items'];

        self::assertIsArray($items);
        self::assertSame(
            [
                ['bea@example.test', 'Ana Demo', 'staff'],
                ['zoe@example.test', 'Ana Demo', 'staff'],
                ['ana@example.test', 'Sam Demo', 'staff'],
            ],
            array_map(static function (mixed $person): array {
                self::assertIsArray($person);
                self::assertSame(['id', 'email', 'name', 'role'], array_keys($person));

                return [$person['email'], $person['name'], $person['role']];
            }, $items),
        );
    }

    public function testARemovedPersonIsACustomerAtOnceAndKeepsTheirSteps(): void
    {
        $sam = $this->addStaff('sam@example.test', 'Sam Demo');
        $token = self::accessToken($this->post('/api/auth/login', [
            'email' => 'sam@example.test',
            'password' => 'staff horse',
        ]));
        $this->addLine();
        $session = $this->session();
        $this->asAccount('POST', "/api/payments/mock/{$session}/pay", $this->token);
        $bytes = self::column('SELECT id FROM orders')[0];
        self::assertIsString($bytes);
        $order = '/api/staff/orders/' . UuidV7::toText($bytes);
        self::assertSame(200, $this->asAccount('POST', "{$order}/step", $token, ['step' => 'making'])->status);

        $answer = $this->remove($sam);

        self::assertSame([204, ''], [$answer->status, $answer->body]);
        // The same token worked a moment ago.
        self::assertSame(403, $this->asAccount('GET', $order, $token)->status);
        self::assertSame('customer', $this->asAccount('GET', '/api/me', $token)->json()['role']);
        $steps = $this->asAccount('GET', $order, $this->admin)->json()['steps'];
        self::assertIsArray($steps);
        self::assertIsArray($steps[2]);
        self::assertSame(['making', 'Sam Demo'], [$steps[2]['step'], $steps[2]['by']]);
    }

    public function testOnlyAStaffAccountCanBeRemoved(): void
    {
        $sam = $this->addStaff('sam@example.test', 'Sam Demo');
        self::assertSame(204, $this->remove($sam)->status);
        $ids = [
            $sam,
            self::idOf('customer'),
            self::idOf('admin'),
            self::COASTER,
            'one',
            '%C3%A9',
            '%FF',
            str_repeat('a', 300),
        ];
        $before = self::column('SELECT CONCAT(email, role) FROM users ORDER BY email');

        foreach ($ids as $id) {
            self::assertSame(404, $this->remove($id)->status, $id);
        }

        self::assertSame($before, self::column('SELECT CONCAT(email, role) FROM users ORDER BY email'));
    }

    public function testARemovedPersonComesBackByEmail(): void
    {
        $sam = $this->addStaff('sam@example.test', 'Sam Demo');
        $this->remove($sam);

        $answer = $this->bringBack(['email' => ' Sam@Example.test ']);

        self::assertSame(200, $answer->status);
        self::assertSame(
            ['id' => $sam, 'email' => 'sam@example.test', 'name' => 'Sam Demo', 'role' => 'staff'],
            $answer->json(),
        );
        // The second removal works like the first.
        self::assertSame(204, $this->remove($sam)->status);
        self::assertSame(200, $this->bringBack(['email' => 'sam@example.test'])->status);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, string}>
     */
    public static function wrongEmails(): iterable
    {
        $never = 'Nobody with that email was on the staff.';

        yield 'none' => [[], 'missing', 'Write an email.'];
        yield 'no email' => [['email' => 'sam'], 'invalid', "That doesn't look like an email."];
        yield 'an unknown one' => [['email' => 'nobody@example.test'], 'invalid', $never];
        // Anyone can register any email. Such an account never joins the staff.
        yield 'a customer' => [['email' => 'casey@example.test'], 'invalid', $never];
        yield 'another spelling' => [['email' => 'sám@example.test'], 'invalid', $never];
        yield 'the staff' => [
            ['email' => 'bea@example.test'],
            'invalid',
            'That person is on the staff already.',
        ];
        yield 'a role' => [
            ['email' => 'sam@example.test', 'role' => 'admin'],
            'unknown',
            "This field isn't used here.",
        ];
    }

    /**
     * @param array<string, mixed> $fields
     */
    #[DataProvider('wrongEmails')]
    public function testAnyOtherBodyChangesNothing(array $fields, string $code, string $detail): void
    {
        $this->register('casey@example.test');
        $this->addStaff('bea@example.test', 'Bea Demo');
        $this->remove($this->addStaff('sam@example.test', 'Sam Demo'));

        $answer = $this->bringBack($fields);
        $problems = $answer->json()['problems'] ?? null;

        self::assertSame(400, $answer->status);
        self::assertIsArray($problems);
        self::assertCount(1, $problems);
        self::assertIsArray($problems[0]);
        self::assertSame([$code, $detail], [$problems[0]['code'], $problems[0]['detail']]);
        self::assertSame(['bea@example.test'], self::column("SELECT email FROM users WHERE role = 'staff'"));
        self::assertSame(1, self::rowCount("users WHERE role = 'admin'"));
    }

    public function testTheAdminNeverJoinsTheStaff(): void
    {
        $email = self::column("SELECT email FROM users WHERE role = 'admin'")[0];
        // No route gives an admin this mark. The admin keeps the role even with it.
        self::db()->exec("UPDATE users SET was_staff = TRUE WHERE role = 'admin'");

        self::assertSame(400, $this->bringBack(['email' => $email])->status);
        self::assertSame([$email], self::column("SELECT email FROM users WHERE role = 'admin'"));
    }

    public function testTheAdminsWritesHaveAWindowOfTheirOwn(): void
    {
        for ($i = 1; $i <= 60; $i++) {
            self::assertSame(404, $this->remove('one')->status);
        }

        self::assertSame(429, $this->remove('one')->status);
        // Moving an order counts in the window for the staff's writes.
        $move = $this->asAccount('POST', '/api/staff/orders/one/step', $this->admin, ['step' => 'making']);
        self::assertSame(404, $move->status);
    }

    public function testTheAdminsListCountsWithTheReadsOfTheOrders(): void
    {
        foreach (['/api/admin/staff' => 70, '/api/staff/orders' => 50] as $path => $times) {
            for ($i = 1; $i <= $times; $i++) {
                self::assertSame(200, $this->asAccount('GET', $path, $this->admin)->status);
            }
        }

        self::assertSame(429, $this->asAccount('GET', '/api/admin/staff', $this->admin)->status);
    }

    private function addStaff(string $email, string $name): string
    {
        $answer = $this->asAccount(
            'POST',
            '/api/admin/staff',
            $this->admin,
            ['email' => $email, 'password' => 'staff horse', 'name' => $name],
        );
        self::assertSame(201, $answer->status);
        $id = $answer->json()['id'];
        self::assertIsString($id);

        return $id;
    }

    private function remove(string $id): Answer
    {
        return $this->asAccount('DELETE', "/api/admin/staff/{$id}", $this->admin);
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function bringBack(array $fields): Answer
    {
        return $this->asAccount('POST', '/api/admin/staff/former', $this->admin, $fields);
    }

    private static function idOf(string $role): string
    {
        $id = self::column("SELECT id FROM users WHERE role = '{$role}' ORDER BY id LIMIT 1")[0];
        self::assertIsString($id);

        return UuidV7::toText($id);
    }
}
