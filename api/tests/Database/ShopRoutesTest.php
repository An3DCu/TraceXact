<?php

declare(strict_types=1);

namespace TraceXact\Tests\Database;

use PHPUnit\Framework\Attributes\DataProvider;
use TraceXact\Data\Migrator;

/**
 * The four open routes read the seed. The texts and prices are typed by hand from the shop's words.
 * The ids come from the seed. They were made once with UuidV7.
 */
final class ShopRoutesTest extends RouteTestCase
{
    public function testTheCatalogListsTheNineItemsInOrder(): void
    {
        $answer = $this->send('GET', '/api/catalog');

        self::assertSame(200, $answer->status);
        self::assertSame(['items' => [
            ['id' => '01a27b6f-ed01-7e3b-b15b-842ca7b32ff6', 'name' => 'Coaster', 'material' => 'wood', 'price_cents' => 1200, 'description' => "It's oak, 10 cm across. Your line goes across the middle."],
            ['id' => '01a27b6f-ed03-71bf-b6a3-e7a9b29880d0', 'name' => 'Cutting board', 'material' => 'wood', 'price_cents' => 3400, 'description' => "It's beech, 30 by 20 cm. Your line runs along the bottom edge."],
            ['id' => '01a27b6f-ed05-7d54-896e-21cf4715ded9', 'name' => 'Door sign', 'material' => 'wood', 'price_cents' => 2900, 'description' => "It's walnut, 25 by 8 cm. Two holes take the screws. Your line is the sign."],
            ['id' => '01a27b6f-ed07-7969-a067-50e1378f4929', 'name' => 'Tumbler', 'material' => 'glass', 'price_cents' => 1800, 'description' => "It's clear glass and holds 300 ml. Your line wraps once around the side."],
            ['id' => '01a27b6f-ed09-7549-befb-5741367a41f6', 'name' => 'Wine glass', 'material' => 'glass', 'price_cents' => 2200, 'description' => "It's clear glass on a stem and holds 350 ml. Your line sits on the bowl."],
            ['id' => '01a27b6f-ed0b-784e-8e15-cfac8e70aa96', 'name' => 'Award', 'material' => 'glass', 'price_cents' => 4500, 'description' => "It's a block of thick glass on a black base, 15 cm tall. Your line is the award's name."],
            ['id' => '01a27b6f-ed0e-77bb-aa87-d47f5ade21cd', 'name' => 'Keyring', 'material' => 'metal', 'price_cents' => 900, 'description' => "It's brushed steel, 5 cm long. Your line goes on one side."],
            ['id' => '01a27b6f-ed10-7399-ba7d-340329c2d7a1', 'name' => 'Plaque', 'material' => 'metal', 'price_cents' => 3900, 'description' => "It's brass, 20 by 15 cm. A hook on the back holds it on the wall. Your line goes in the middle."],
            ['id' => '01a27b6f-ed12-7053-9cb1-277285a81662', 'name' => 'Business card', 'material' => 'metal', 'price_cents' => 1500, 'description' => "It's black anodized aluminum the size of a card. Your line is the name on it."],
        ]], $answer->json());
    }

    public function testTheTeamListsTheFourStaffInOrder(): void
    {
        $answer = $this->send('GET', '/api/team');

        self::assertSame(200, $answer->status);
        self::assertSame(['items' => [
            ['id' => '01a27b6f-ed14-7f71-8705-2d4698af3b95', 'name' => 'Mara Kovač', 'job' => 'Owner', 'about' => 'Mara started the shop with one laser in a garage. She still runs every first test cut.', 'position' => 1],
            ['id' => '01a27b6f-ed16-7d5a-a2e2-aa8dbbca1ad4', 'name' => 'Dino Hadžić', 'job' => 'Designer', 'about' => "Dino turns a customer's sketch into a clean line. He cares most about the small letters.", 'position' => 2],
            ['id' => '01a27b6f-ed18-74e7-9fca-41b09f93f84d', 'name' => 'Lea Marić', 'job' => 'Glass and metal', 'about' => 'Lea knows how each material takes the beam. She sets the power for every order.', 'position' => 3],
            ['id' => '01a27b6f-ed1a-735b-a0e8-4ef5cdc7cb1a', 'name' => 'Tarik Begić', 'job' => 'Orders', 'about' => 'Tarik packs every piece and answers every question. He knows where each order is.', 'position' => 4],
        ]], $answer->json());
    }

    public function testThePortfolioStartsEmpty(): void
    {
        $answer = $this->send('GET', '/api/portfolio');

        self::assertSame(200, $answer->status);
        self::assertSame(['items' => []], $answer->json());
    }

    public function testAboutReadsTheSeededText(): void
    {
        $answer = $this->send('GET', '/api/about');

        self::assertSame(200, $answer->status);
        self::assertSame(
            ['text' => 'TraceXact engraves wood, glass and metal to order. Each piece takes a line of your own.'
                . ' You can buy one through a test checkout. No money moves. Quotes for your own design and order'
                . ' tracking come in later versions. The shop and its staff are made up. This site is a portfolio'
                . ' project.'],
            $answer->json(),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function openRoutes(): iterable
    {
        yield 'catalog' => ['/api/catalog'];
        yield 'portfolio' => ['/api/portfolio'];
        yield 'team' => ['/api/team'];
        yield 'about' => ['/api/about'];
    }

    #[DataProvider('openRoutes')]
    public function testEachOpenRouteTakes120TriesAMinuteFromOneAddress(string $path): void
    {
        for ($try = 1; $try <= 120; $try++) {
            self::assertSame(200, $this->send('GET', $path)->status, "try {$try}");
        }

        $answer = $this->send('GET', $path);

        self::assertSame(429, $answer->status);
        self::assertSame('60', $answer->header('Retry-After'));
        // Another address has its own window.
        self::assertSame(200, $this->send('GET', $path, address: $this->newAddress())->status);
    }

    public function testTheFourWindowsAreSeparate(): void
    {
        for ($try = 1; $try <= 120; $try++) {
            $this->send('GET', '/api/catalog');
        }

        self::assertSame(429, $this->send('GET', '/api/catalog')->status);
        self::assertSame(200, $this->send('GET', '/api/portfolio')->status);
        self::assertSame(200, $this->send('GET', '/api/team')->status);
        self::assertSame(200, $this->send('GET', '/api/about')->status);
    }

    public function testTheOpenRoutesNeedNoToken(): void
    {
        foreach (['/api/catalog', '/api/portfolio', '/api/team', '/api/about'] as $path) {
            self::assertSame(200, $this->send('GET', $path, ['Authorization' => 'Bearer not-a-token'])->status, $path);
        }
    }

    public function testASecondMigrateKeepsTheAdminsEdits(): void
    {
        self::db()->exec("UPDATE about_text SET text = 'Changed by the admin.' WHERE id = 1");

        $applied = (new Migrator(self::db(), self::migrations()))->migrate();

        self::assertSame([], $applied);
        self::assertSame(['text' => 'Changed by the admin.'], $this->send('GET', '/api/about')->json());
    }
}
