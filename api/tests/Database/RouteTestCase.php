<?php

declare(strict_types=1);

namespace TraceXact\Tests\Database;

use PDO;
use TraceXact\Tests\Support\Answer;
use TraceXact\Tests\Support\FakeClock;
use TraceXact\Tests\Support\FakeMailer;
use TraceXact\Tests\Support\Http;

/**
 * This class sends requests through the whole API against the test database. Each test moves its
 * own clock.
 */
abstract class RouteTestCase extends DatabaseTestCase
{
    protected FakeClock $clock;
    protected FakeMailer $mailer;

    private int $nextAddress = 1;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = new FakeClock();
        $this->mailer = new FakeMailer();
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, string> $cookies
     */
    protected function send(
        string $method,
        string $uri,
        array $headers = [],
        string $body = '',
        array $cookies = [],
        string $address = Http::ADDRESS,
    ): Answer {
        return Http::send(
            $method,
            $uri,
            $headers,
            $body,
            static fn(): PDO => self::db(),
            clock: $this->clock,
            cookies: $cookies,
            address: $address,
            mailer: $this->mailer,
        );
    }

    /**
     * This method sends JSON from the shop's own page.
     *
     * @param array<string, mixed> $fields
     * @param array<string, string> $headers
     */
    protected function post(string $path, array $fields, array $headers = [], ?string $address = null): Answer
    {
        return $this->send(
            'POST',
            $path,
            ['Content-Type' => 'application/json', 'Origin' => Http::ORIGIN] + $headers,
            json_encode($fields, JSON_THROW_ON_ERROR),
            address: $address ?? $this->newAddress(),
        );
    }

    /**
     * This method registers from an address no other request used. Register's own limit stays out
     * of the way.
     */
    protected function register(
        string $email = 'casey@example.test',
        string $password = 'correct horse',
        string $name = 'Casey Demo',
    ): Answer {
        return $this->post('/api/auth/register', ['email' => $email, 'password' => $password, 'name' => $name]);
    }

    /**
     * This method registers a new account. Then it gives the account a role straight in the
     * database.
     */
    protected function tokenFor(string $role): string
    {
        static $count = 0;
        $count++;
        $token = self::accessToken($this->register("{$role}{$count}@example.test"));
        self::db()->prepare('UPDATE users SET role = ? WHERE email = ?')->execute([$role, "{$role}{$count}@example.test"]);

        return $token;
    }

    /**
     * This method reads the routes under a path from the spec. A route added later is in it too.
     *
     * @return list<array{string, string}> It holds each route's method and path.
     */
    protected static function routesInTheSpec(string $start): array
    {
        $spec = file_get_contents(dirname(__DIR__, 3) . '/docs/openapi.yaml');
        self::assertIsString($spec);
        $routes = [];
        $path = '';

        foreach (explode("\n", $spec) as $line) {
            if (preg_match("#^  '?(/[^':]+)'?:$#", $line, $match) === 1) {
                $path = $match[1];
            } elseif (preg_match('/^    (get|post|put|patch|delete):$/', $line, $match) === 1) {
                if (str_starts_with($path, $start)) {
                    $routes[] = [strtoupper($match[1]), $path];
                }
            }
        }

        return $routes;
    }

    /**
     * This method sends JSON with a token from the shop's own page.
     *
     * @param array<string, mixed>|null $fields Null sends no body.
     * @param array<string, string> $headers
     */
    protected function asAccount(string $method, string $path, string $token, ?array $fields = null, array $headers = []): Answer
    {
        return $this->send(
            $method,
            $path,
            $headers + ['Content-Type' => 'application/json', 'Origin' => Http::ORIGIN, 'Authorization' => "Bearer {$token}"],
            $fields === null ? '' : json_encode($fields, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        );
    }

    protected function newAddress(): string
    {
        // 198.51.100.0/24 is set aside for documentation by RFC 5737.
        return '198.51.100.' . $this->nextAddress++;
    }

    protected static function accessToken(Answer $answer): string
    {
        $token = $answer->json()['access_token'] ?? null;
        self::assertIsString($token);

        return $token;
    }

    /**
     * @return array<string, string> It holds each cookie the answer set. Each key is a name.
     */
    protected static function cookies(Answer $answer): array
    {
        $lines = $answer->headers['Set-Cookie'] ?? [];
        self::assertIsArray($lines);
        $cookies = [];

        foreach ($lines as $line) {
            [$pair] = explode(';', (string) $line, 2);
            [$name, $value] = explode('=', $pair, 2);
            $cookies[$name] = $value;
        }

        return $cookies;
    }

    /**
     * @param array<string, string> $cookies
     * @return array<string, string> It holds the headers refresh and log out need from the shop's
     * page.
     */
    protected static function fromPage(array $cookies, ?string $accessToken = null): array
    {
        $headers = ['Origin' => Http::ORIGIN, 'X-CSRF-Token' => $cookies['tx_csrf'] ?? ''];

        if ($accessToken !== null) {
            $headers['Authorization'] = 'Bearer ' . $accessToken;
        }

        return $headers;
    }
}
