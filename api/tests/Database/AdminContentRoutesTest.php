<?php

declare(strict_types=1);

namespace TraceXact\Tests\Database;

use PHPUnit\Framework\Attributes\DataProvider;
use TraceXact\App;
use TraceXact\Tests\Support\Http;

final class AdminContentRoutesTest extends RouteTestCase
{
    private const COASTER = '01a27b6f-ed01-7e3b-b15b-842ca7b32ff6';
    private const MARA = '01a27b6f-ed14-7f71-8705-2d4698af3b95';
    private const UNKNOWN = '019b0a00-0000-7000-8000-0000000000ff';

    /**
     * This method lists every admin content route with a body that would pass. The list is typed by
     * hand.
     *
     * @return array<string, array{string, string, array<string, mixed>|null}>
     */
    private static function routes(): array
    {
        return [
            'PUT catalog' => ['PUT', '/api/admin/catalog/' . self::COASTER, ['name' => 'Coaster', 'description' => 'Oak.', 'price_cents' => 1300]],
            'POST portfolio' => ['POST', '/api/admin/portfolio', ['title' => 'A sign', 'description' => '', 'position' => 1]],
            'PUT portfolio' => ['PUT', '/api/admin/portfolio/' . self::UNKNOWN, ['title' => 'A sign', 'description' => '', 'position' => 1]],
            'DELETE portfolio' => ['DELETE', '/api/admin/portfolio/' . self::UNKNOWN, null],
            'POST team' => ['POST', '/api/admin/team', ['name' => 'Ana Demo', 'job' => 'Helper', 'about' => 'She helps.', 'position' => 5]],
            'PUT team' => ['PUT', '/api/admin/team/' . self::MARA, ['name' => 'Mara Kovač', 'job' => 'Owner', 'about' => 'She owns it.', 'position' => 1]],
            'DELETE team' => ['DELETE', '/api/admin/team/' . self::MARA, null],
            'PUT about' => ['PUT', '/api/admin/about', ['text' => 'New words.']],
        ];
    }

    /**
     * @return iterable<string, array{string, string, array<string, mixed>|null}>
     */
    public static function adminRoutes(): iterable
    {
        yield from self::routes();
    }

    public function testTheListCoversEveryAdminContentRoute(): void
    {
        $registered = [];

        foreach (App::create(Http::settings())->engine->router()->getRoutes() as $route) {
            $isAdmins = str_starts_with($route->pattern, '/api/admin/');

            if ($isAdmins && !str_starts_with($route->pattern, '/api/admin/staff')) {
                foreach (array_diff($route->methods, ['HEAD', 'OPTIONS']) as $method) {
                    $registered[] = $method . ' ' . preg_replace('/\/@id$/', '', $route->pattern);
                }
            }
        }

        $listed = array_map(
            static fn(array $route): string => $route[0] . ' ' . preg_replace('/\/[0-9a-f-]{36}$/', '', $route[1]),
            array_values(self::routes()),
        );
        sort($registered);
        sort($listed);
        self::assertSame($listed, $registered);
    }

    /**
     * @param array<string, mixed>|null $fields
     */
    #[DataProvider('adminRoutes')]
    public function testNoTokenGets401(string $method, string $path, ?array $fields): void
    {
        $answer = $this->send($method, $path, ['Content-Type' => 'application/json', 'Origin' => Http::ORIGIN], $fields === null ? '' : (string) json_encode($fields));

        self::assertSame(401, $answer->status);
    }

    /**
     * @param array<string, mixed>|null $fields
     */
    #[DataProvider('adminRoutes')]
    public function testACustomerAndStaffGet403(string $method, string $path, ?array $fields): void
    {
        foreach (['customer', 'staff'] as $role) {
            $answer = $this->asAccount($method, $path, $this->tokenFor($role), $fields);

            self::assertSame(403, $answer->status, $role);
            self::assertSame("Your account can't do that.", $answer->json()['title'], $role);
        }
    }

    /**
     * @param array<string, mixed>|null $fields
     */
    #[DataProvider('adminRoutes')]
    public function testAnotherOriginGets403(string $method, string $path, ?array $fields): void
    {
        $answer = $this->asAccount($method, $path, $this->tokenFor('admin'), $fields, ['Origin' => 'https://elsewhere.example']);

        self::assertSame(403, $answer->status);
        self::assertSame("This request didn't come from the shop.", $answer->json()['title']);
    }

    public function testANonAdminWithAnUnknownIdLearnsNothing(): void
    {
        $answer = $this->asAccount('DELETE', '/api/admin/team/' . self::UNKNOWN, $this->tokenFor('staff'));

        self::assertSame(403, $answer->status);
    }

    public function testAWrongBodyOnAnUnknownIdGets400First(): void
    {
        $answer = $this->asAccount('PUT', '/api/admin/team/' . self::UNKNOWN, $this->tokenFor('admin'), ['name' => '']);

        self::assertSame(400, $answer->status);
    }

    /**
     * @return iterable<string, array{string, string, array<string, mixed>|null}>
     */
    public static function routesWithAnId(): iterable
    {
        yield 'PUT catalog' => ['PUT', '/api/admin/catalog/', ['name' => 'Coaster', 'description' => 'Oak.', 'price_cents' => 1300]];
        yield 'PUT portfolio' => ['PUT', '/api/admin/portfolio/', ['title' => 'A sign', 'description' => '', 'position' => 1]];
        yield 'DELETE portfolio' => ['DELETE', '/api/admin/portfolio/', null];
        yield 'PUT team' => ['PUT', '/api/admin/team/', ['name' => 'Ana Demo', 'job' => 'Helper', 'about' => 'She helps.', 'position' => 5]];
        yield 'DELETE team' => ['DELETE', '/api/admin/team/', null];
    }

    /**
     * @param array<string, mixed>|null $fields
     */
    #[DataProvider('routesWithAnId')]
    public function testAnUnknownOrMalformedIdGets404(string $method, string $path, ?array $fields): void
    {
        $admin = $this->tokenFor('admin');

        foreach ([self::UNKNOWN, 'not-a-uuid', strtoupper(self::COASTER)] as $id) {
            $answer = $this->asAccount($method, $path . $id, $admin, $fields);

            self::assertSame(404, $answer->status, $id);
            self::assertSame("There's nothing here.", $answer->json()['title'], $id);
        }
    }

    public function testTheAdminChangesAnItem(): void
    {
        $answer = $this->asAccount('PUT', '/api/admin/catalog/' . self::COASTER, $this->tokenFor('admin'), [
            'name' => '  Round   coaster ',
            'description' => "Oak.\r\nTwo lines.",
            'price_cents' => 1350,
        ]);

        $expected = [
            'id' => self::COASTER,
            'name' => 'Round coaster',
            'material' => 'wood',
            'price_cents' => 1350,
            'description' => "Oak.\nTwo lines.",
        ];
        self::assertSame(200, $answer->status);
        self::assertSame($expected, $answer->json());
        self::assertSame($expected, $this->items('/api/catalog')[0] ?? null);
    }

    public function testTheMaterialCantChange(): void
    {
        $answer = $this->asAccount('PUT', '/api/admin/catalog/' . self::COASTER, $this->tokenFor('admin'), [
            'name' => 'Coaster',
            'material' => 'glass',
            'description' => 'Oak.',
            'price_cents' => 1200,
        ]);

        self::assertSame(400, $answer->status);
        self::assertSame(
            [['field' => 'material', 'code' => 'unknown', 'detail' => "This field isn't used here."]],
            $answer->json()['problems'],
        );
    }

    public function testTheAdminAddsChangesAndRemovesAPortfolioPiece(): void
    {
        $admin = $this->tokenFor('admin');

        $added = $this->asAccount('POST', '/api/admin/portfolio', $admin, ['title' => 'Oak sign', 'description' => '', 'position' => 2]);
        self::assertSame(201, $added->status);
        $id = $added->json()['id'];
        self::assertIsString($id);
        self::assertSame(['id' => $id, 'title' => 'Oak sign', 'description' => '', 'position' => 2], $added->json());

        $changed = $this->asAccount('PUT', "/api/admin/portfolio/{$id}", $admin, ['title' => 'Walnut sign', 'description' => 'Cut deep.', 'position' => 3]);
        self::assertSame(['id' => $id, 'title' => 'Walnut sign', 'description' => 'Cut deep.', 'position' => 3], $changed->json());
        self::assertSame(['items' => [$changed->json()]], $this->send('GET', '/api/portfolio')->json());

        $removed = $this->asAccount('DELETE', "/api/admin/portfolio/{$id}", $admin);
        self::assertSame(204, $removed->status);
        self::assertSame('', $removed->body);
        self::assertSame(['items' => []], $this->send('GET', '/api/portfolio')->json());
    }

    public function testTheTeamSortsByPosition(): void
    {
        $admin = $this->tokenFor('admin');
        // Lea leaves position 3 first. A clash would get 409.
        $moved = $this->asAccount('PUT', '/api/admin/team/01a27b6f-ed18-74e7-9fca-41b09f93f84d', $admin, ['name' => 'Lea Marić', 'job' => 'Glass and metal', 'about' => 'She sets the power.', 'position' => 9]);
        $added = $this->asAccount('POST', '/api/admin/team', $admin, ['name' => 'Ana Demo', 'job' => 'Helper', 'about' => 'She helps.', 'position' => 3]);
        self::assertSame([200, 201], [$moved->status, $added->status]);

        $names = array_column($this->items('/api/team'), 'name');

        self::assertSame(['Mara Kovač', 'Dino Hadžić', 'Ana Demo', 'Tarik Begić', 'Lea Marić'], $names);
    }

    public function testATakenPositionGets409(): void
    {
        $admin = $this->tokenFor('admin');

        $added = $this->asAccount('POST', '/api/admin/team', $admin, ['name' => 'Ana Demo', 'job' => 'Helper', 'about' => 'She helps.', 'position' => 2]);
        $moved = $this->asAccount('PUT', '/api/admin/team/' . self::MARA, $admin, ['name' => 'Mara Kovač', 'job' => 'Owner', 'about' => 'She owns it.', 'position' => 4]);

        foreach ([$added, $moved] as $answer) {
            self::assertSame(409, $answer->status);
            self::assertSame([
                'type' => 'about:blank',
                'title' => 'That position is taken.',
                'status' => 409,
                'problems' => [['field' => 'position', 'code' => 'taken', 'detail' => 'That position is taken.']],
            ], $answer->json());
        }

        self::assertCount(4, $this->items('/api/team'));
    }

    public function testMarkupComesBackAsTheSameText(): void
    {
        $markup = '<script>alert(1)</script> & "quotes"';

        $answer = $this->asAccount('PUT', '/api/admin/about', $this->tokenFor('admin'), ['text' => $markup]);

        self::assertSame(['text' => $markup], $answer->json());
        self::assertSame(['text' => $markup], $this->send('GET', '/api/about')->json());
    }

    public function testTheAdminsWritesTake60AMinute(): void
    {
        $admin = $this->tokenFor('admin');

        for ($try = 1; $try <= 60; $try++) {
            self::assertSame(200, $this->asAccount('PUT', '/api/admin/about', $admin, ['text' => "Try {$try}."])->status, "try {$try}");
        }

        $answer = $this->asAccount('PUT', '/api/admin/about', $admin, ['text' => 'One more.']);
        self::assertSame(429, $answer->status);
        self::assertSame('60', $answer->header('Retry-After'));

        // A second admin account has its own window.
        self::assertSame(200, $this->asAccount('PUT', '/api/admin/about', $this->tokenFor('admin'), ['text' => 'Mine.'])->status);

        $this->clock->advance(60);
        self::assertSame(200, $this->asAccount('PUT', '/api/admin/about', $admin, ['text' => 'Later.'])->status);
    }

    public function testAFailedBodyStillCountsATry(): void
    {
        $admin = $this->tokenFor('admin');

        for ($try = 1; $try <= 60; $try++) {
            $this->asAccount('PUT', '/api/admin/about', $admin, ['text' => '']);
        }

        self::assertSame(429, $this->asAccount('PUT', '/api/admin/about', $admin, ['text' => 'Fine.'])->status);
    }

    public function testTheAdminRemovesAStaffMember(): void
    {
        $answer = $this->asAccount('DELETE', '/api/admin/team/' . self::MARA, $this->tokenFor('admin'));

        self::assertSame(204, $answer->status);
        self::assertSame(['Dino Hadžić', 'Lea Marić', 'Tarik Begić'], array_column($this->items('/api/team'), 'name'));
    }

    public function testAboutTakesItsLargestBody(): void
    {
        $text = str_repeat("\u{1F600}", 2000);
        $body = (string) json_encode(['text' => $text], JSON_UNESCAPED_UNICODE);
        // {"text":" is 9 bytes. The text is 8,000 bytes. "} is 2 bytes.
        self::assertSame(8011, strlen($body));

        $answer = $this->send('PUT', '/api/admin/about', [
            'Content-Type' => 'application/json',
            'Origin' => Http::ORIGIN,
            'Authorization' => 'Bearer ' . $this->tokenFor('admin'),
        ], $body);

        self::assertSame(200, $answer->status);
        self::assertSame(['text' => $text], $this->send('GET', '/api/about')->json());
    }

    public function testTheStaffAccountRouteChecksOriginToo(): void
    {
        $answer = $this->asAccount('POST', '/api/admin/staff', $this->tokenFor('admin'), [
            'email' => 'robin@example.test',
            'password' => 'correct horse',
            'name' => 'Robin Demo',
        ], ['Origin' => 'https://elsewhere.example']);

        self::assertSame(403, $answer->status);
        self::assertSame("This request didn't come from the shop.", $answer->json()['title']);
    }

    public function testTheStaffAccountRouteSharesTheAdminsWindow(): void
    {
        $admin = $this->tokenFor('admin');

        for ($try = 1; $try <= 59; $try++) {
            $this->asAccount('PUT', '/api/admin/about', $admin, ['text' => "Try {$try}."]);
        }

        $sixtieth = $this->asAccount('POST', '/api/admin/staff', $admin, ['email' => 'robin@example.test', 'password' => 'correct horse', 'name' => 'Robin Demo']);
        $sixtyFirst = $this->asAccount('POST', '/api/admin/staff', $admin, ['email' => 'sam@example.test', 'password' => 'correct horse', 'name' => 'Sam Demo']);

        self::assertSame(201, $sixtieth->status);
        self::assertSame(429, $sixtyFirst->status);
    }

    public function testACustomerFromAnotherPageHearsTheOriginLine(): void
    {
        $answer = $this->asAccount('PUT', '/api/admin/about', $this->tokenFor('customer'), ['text' => 'Mine.'], ['Origin' => 'https://elsewhere.example']);

        self::assertSame(403, $answer->status);
        self::assertSame("This request didn't come from the shop.", $answer->json()['title']);
    }

    public function testANonAdminsTriesCountNowhere(): void
    {
        $customer = $this->tokenFor('customer');
        // Register's own limit already wrote rows. The refused tries must add none.
        $before = self::number('SELECT COUNT(*) FROM rate_limits');

        for ($try = 1; $try <= 61; $try++) {
            self::assertSame(403, $this->asAccount('PUT', '/api/admin/about', $customer, ['text' => 'Mine.'])->status, "try {$try}");
        }

        self::assertSame($before, self::number('SELECT COUNT(*) FROM rate_limits'));
        self::assertSame(200, $this->asAccount('PUT', '/api/admin/about', $this->tokenFor('admin'), ['text' => 'Fine.'])->status);
    }

    public function testAFullWindowComesBeforeAWrongBody(): void
    {
        $admin = $this->tokenFor('admin');

        for ($try = 1; $try <= 60; $try++) {
            $this->asAccount('PUT', '/api/admin/about', $admin, ['text' => "Try {$try}."]);
        }

        self::assertSame(429, $this->asAccount('PUT', '/api/admin/about', $admin, ['text' => ''])->status);
    }

    public function testAnEditThatKeepsItsPositionPasses(): void
    {
        $answer = $this->asAccount('PUT', '/api/admin/team/' . self::MARA, $this->tokenFor('admin'), [
            'name' => 'Mara Kovač',
            'job' => 'Owner',
            'about' => 'She still runs every first test cut.',
            'position' => 1,
        ]);

        self::assertSame(200, $answer->status);
        self::assertSame(1, $answer->json()['position']);
        self::assertSame('She still runs every first test cut.', $answer->json()['about']);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function items(string $path): array
    {
        $items = $this->send('GET', $path)->json()['items'] ?? null;
        self::assertIsArray($items);

        /** @var list<array<string, mixed>> $items */
        return $items;
    }
}
