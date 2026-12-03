<?php

declare(strict_types=1);

namespace TraceXact\Tests\Support;

use Closure;
use PDO;
use PDOException;
use TraceXact\App;
use TraceXact\Config\DatabaseSettings;
use TraceXact\Config\Settings;
use TraceXact\Security\SigningSecret;

/**
 * Sends one request through the API inside a test. It sets up the request as PHP-FPM would.
 */
final class Http
{
    /** This is the test secret from phpunit.xml. It's 32 zero bytes. */
    public const TEST_SECRET = 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=';

    /**
     * @param array<string, string> $headers
     * @param ?Closure(): PDO $connect The database. Without one, every connection fails.
     */
    public static function send(
        string $method,
        string $uri,
        array $headers = [],
        string $body = '',
        ?Closure $connect = null,
        bool $debug = false,
    ): Answer {
        self::setServer($method, $uri, $headers);

        $stream = tempnam(sys_get_temp_dir(), 'body');
        file_put_contents((string) $stream, $body);

        $connect ??= static fn(): PDO => throw new PDOException('No database in this test.');
        $app = App::create(self::settings($debug), $connect);

        ob_start();

        try {
            App::handle($app, $debug, (string) $stream);
        } finally {
            ob_end_clean();
            unlink((string) $stream);
        }

        $response = $app->response();

        /** @var array<string, int|string|list<string>> $sent */
        $sent = $response->headers();

        $status = $response->status();

        return new Answer(is_int($status) ? $status : 0, $sent, $response->getBody());
    }

    public static function settings(bool $debug = false): Settings
    {
        return new Settings(
            new DatabaseSettings('127.0.0.1', 1, 'none', 'none', 'none'),
            SigningSecret::fromBase64(self::TEST_SECRET),
            $debug,
        );
    }

    /**
     * Sets the request the way PHP-FPM fills $_SERVER.
     *
     * @param array<string, string> $headers
     */
    public static function setServer(string $method, string $uri, array $headers = []): void
    {
        foreach (array_keys($_SERVER) as $key) {
            if (str_starts_with((string) $key, 'HTTP_') || str_starts_with((string) $key, 'CONTENT_')) {
                unset($_SERVER[$key]);
            }
        }

        $_SERVER['REQUEST_METHOD'] = $method;
        $_SERVER['REQUEST_URI'] = $uri;
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
        $_REQUEST = [];

        $query = parse_url($uri, PHP_URL_QUERY);
        $_GET = [];

        if (is_string($query)) {
            parse_str($query, $_GET);
            $_REQUEST = $_GET;
        }

        foreach ($headers as $name => $value) {
            $key = strtoupper(str_replace('-', '_', $name));
            $key = in_array($key, ['CONTENT_LENGTH', 'CONTENT_TYPE'], true) ? $key : 'HTTP_' . $key;
            $_SERVER[$key] = $value;
        }
    }
}
