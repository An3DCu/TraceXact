<?php

declare(strict_types=1);

namespace TraceXact\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;
use TraceXact\App;
use TraceXact\Docs\SpecFile;
use TraceXact\Http\Problem;
use TraceXact\Security\OpenRoutes;
use TraceXact\Services\ContentRules;
use TraceXact\Tests\Support\Http;

final class SpecTest extends TestCase
{
    public function testTheCommittedSpecMatchesTheCode(): void
    {
        $committed = (string) file_get_contents(SpecFile::path());

        self::assertSame(
            SpecFile::build(),
            $committed,
            'docs/openapi.yaml is behind the code. Run composer spec and commit the file.',
        );
    }

    public function testTheSpecIsOpenApi32(): void
    {
        self::assertSame('3.2.0', self::spec()['openapi']);
    }

    public function testEveryRouteIsInTheSpecAndNothingElse(): void
    {
        $routes = [];

        foreach (App::create(Http::settings())->engine->router()->getRoutes() as $route) {
            // Flight adds HEAD and OPTIONS to every route by itself. The spec lists what each route
            // names.
            // Flight names a path's param @id. OpenAPI names it {id}.
            $path = (string) preg_replace('/@(\w+)/', '{$1}', $route->pattern);

            foreach (array_diff($route->methods, ['HEAD', 'OPTIONS']) as $method) {
                $routes[] = "{$method} {$path}";
            }
        }

        sort($routes);
        self::assertSame($routes, self::operations());
    }

    public function testThePathsFollowTheTagsOrder(): void
    {
        self::assertSame([
            '/api/health',
            '/api/auth/register',
            '/api/auth/login',
            '/api/auth/refresh',
            '/api/auth/logout',
            '/api/auth/forgot-password',
            '/api/auth/reset-password',
            '/api/me',
            '/api/admin/staff',
            '/api/admin/staff/former',
            '/api/admin/staff/{id}',
            '/api/catalog',
            '/api/portfolio',
            '/api/team',
            '/api/about',
            '/api/cart',
            '/api/cart/lines',
            '/api/cart/lines/{id}',
            '/api/cart/merge',
            '/api/checkout',
            '/api/payments/mock/{id}',
            '/api/payments/mock/{id}/pay',
            '/api/payments/mock/{id}/decline',
            '/api/payments/webhook',
            '/api/orders',
            '/api/orders/{id}',
            '/api/staff/orders',
            '/api/staff/orders/{id}',
            '/api/staff/orders/{id}/step',
            '/api/admin/catalog/{id}',
            '/api/admin/portfolio',
            '/api/admin/portfolio/{id}',
            '/api/admin/team',
            '/api/admin/team/{id}',
            '/api/admin/about',
        ], array_keys(self::paths()));
    }

    public function testTheRoutesWithoutATokenAreTheOpenList(): void
    {
        $open = [];

        foreach (self::paths() as $path => $methods) {
            foreach ($methods as $method => $operation) {
                if (!isset($operation['security'])) {
                    $open[] = strtoupper($method) . ' ' . $path;
                }
            }
        }

        $list = OpenRoutes::LIST;
        sort($open);
        sort($list);
        self::assertSame($list, $open);
    }

    public function testEveryErrorAnswerCarriesAKnownTitle(): void
    {
        $titles = [
            ...array_values(Problem::TITLES),
            Problem::WRONG_LOG_IN,
            Problem::NOT_FROM_SHOP,
            Problem::ANOTHER_STEP,
            Problem::PAYMENT_OVER,
            Problem::NO_PAYMENT_PAGE,
            Problem::BAD_SIGNATURE,
            Problem::DEAD_LINK,
            ContentRules::POSITION_TAKEN,
        ];
        $components = self::spec()['components'] ?? [];
        self::assertIsArray($components);
        $responses = $components['responses'] ?? [];
        self::assertIsArray($responses);

        foreach ($responses as $name => $response) {
            self::assertIsArray($response);
            self::assertContains($response['description'] ?? null, $titles, (string) $name);
        }
    }

    /**
     * @return list<string> It holds each operation as "METHOD /path". The list is sorted.
     */
    private static function operations(): array
    {
        $operations = [];

        foreach (self::paths() as $path => $methods) {
            foreach (array_keys($methods) as $method) {
                $operations[] = strtoupper((string) $method) . ' ' . $path;
            }
        }

        sort($operations);

        return $operations;
    }

    /**
     * @return array<string, array<string, array<string, mixed>>>
     */
    private static function paths(): array
    {
        $paths = self::spec()['paths'] ?? [];
        self::assertIsArray($paths);

        /** @var array<string, array<string, array<string, mixed>>> $paths */
        return $paths;
    }

    /**
     * @return array<string, mixed>
     */
    private static function spec(): array
    {
        $spec = Yaml::parseFile(SpecFile::path());
        self::assertIsArray($spec);

        /** @var array<string, mixed> $spec */
        return $spec;
    }
}
