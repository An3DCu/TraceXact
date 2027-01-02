<?php

declare(strict_types=1);

namespace TraceXact\Tests\Support;

use Closure;
use PDO;
use PDOException;
use Stripe\HttpClient\ClientInterface;
use TraceXact\App;
use TraceXact\Config\DatabaseSettings;
use TraceXact\Config\MailSettings;
use TraceXact\Config\PaymentSettings;
use TraceXact\Config\Settings;
use TraceXact\Mail\Mailer;
use TraceXact\Security\SigningSecret;
use TraceXact\Time\Clock;

/**
 * This class sends one request through the API inside a test. It sets up the request as PHP-FPM
 * would.
 */
final class Http
{
    /** This is the test secret from phpunit.xml. It's 32 zero bytes. */
    public const TEST_SECRET = 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=';

    /** This is the mock provider's test secret from phpunit.xml. It's 32 bytes of 1. */
    public const MOCK_SECRET = 'AQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQEBAQE=';

    /** This is the shop's address in the tests. It matches phpunit.xml. */
    public const ORIGIN = 'http://localhost:8080';

    /** This is a documentation address from RFC 5737. Each test that counts tries picks its own. */
    public const ADDRESS = '192.0.2.1';

    /**
     * @param array<string, string> $headers
     * @param array<string, string> $cookies
     * @param ?Closure(): PDO $connect It opens the database. Without it, every connection fails.
     * @param ?Closure(): bool $sweepNow It says whether a try deletes old rate limit rows. By
     * default no try does.
     */
    public static function send(
        string $method,
        string $uri,
        array $headers = [],
        string $body = '',
        ?Closure $connect = null,
        bool $debug = false,
        ?Clock $clock = null,
        array $cookies = [],
        string $address = self::ADDRESS,
        string $origin = self::ORIGIN,
        ?Closure $sweepNow = null,
        ?PaymentSettings $payments = null,
        ?ClientInterface $stripeHttp = null,
        bool $rateLimits = true,
        ?Mailer $mailer = null,
    ): Answer {
        self::setServer($method, $uri, $headers, $address);
        $_COOKIE = $cookies;

        $stream = tempnam(sys_get_temp_dir(), 'body');
        file_put_contents((string) $stream, $body);

        $connect ??= static fn(): PDO => throw new PDOException('No database in this test.');
        $app = App::create(
            self::settings($debug, $origin, $payments, $rateLimits),
            $connect,
            $clock,
            $sweepNow ?? static fn(): bool => false,
            $stripeHttp,
            $mailer ?? new FakeMailer(),
        );

        ob_start();

        try {
            $app->handle((string) $stream);
        } finally {
            ob_end_clean();
            unlink((string) $stream);
        }

        $response = $app->engine->response();

        /** @var array<string, int|string|list<string>> $sent */
        $sent = $response->headers();

        $status = $response->status();

        return new Answer(is_int($status) ? $status : 0, $sent, $response->getBody());
    }

    public static function settings(
        bool $debug = false,
        string $origin = self::ORIGIN,
        ?PaymentSettings $payments = null,
        bool $rateLimits = true,
    ): Settings {
        return new Settings(
            new DatabaseSettings('127.0.0.1', 1, 'none', 'none', 'none'),
            SigningSecret::fromBase64(self::TEST_SECRET),
            $debug,
            $origin,
            $payments ?? PaymentSettings::mock(self::MOCK_SECRET),
            new MailSettings('127.0.0.1', 1, 'shop@tracexact.test'),
            $rateLimits,
        );
    }

    /**
     * This method sets the request the way PHP-FPM fills $_SERVER.
     *
     * @param array<string, string> $headers
     */
    public static function setServer(
        string $method,
        string $uri,
        array $headers = [],
        string $address = self::ADDRESS,
    ): void {
        foreach (array_keys($_SERVER) as $key) {
            if (str_starts_with((string) $key, 'HTTP_') || str_starts_with((string) $key, 'CONTENT_')) {
                unset($_SERVER[$key]);
            }
        }

        $_SERVER['REQUEST_METHOD'] = $method;
        $_SERVER['REQUEST_URI'] = $uri;
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
        $_SERVER['REMOTE_ADDR'] = $address;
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
