<?php

declare(strict_types=1);

namespace TraceXact\Tests\Unit;

use PHPUnit\Framework\TestCase;
use TraceXact\Tests\Support\Http;

/**
 * The start script runs bin/check-settings.php. This class runs it the same way. Each run gets the
 * settings its test gives it.
 */
final class CheckSettingsTest extends TestCase
{
    public function testGoodSettingsPass(): void
    {
        self::assertSame([0, ''], self::check(Http::TEST_SECRET, 'http://localhost:8080'));
    }

    public function testABadShopAddressStopsTheStart(): void
    {
        self::assertSame(
            [1, "APP_ORIGIN must be a scheme and a host. An example is http://localhost:8080. The API won't start.\n"],
            self::check(Http::TEST_SECRET, 'localhost:8080'),
        );
    }

    public function testAShortSecretStillStopsTheStart(): void
    {
        [$code, $error] = self::check(base64_encode('too short'), 'http://localhost:8080');

        self::assertSame(1, $code);
        self::assertStringStartsWith('TOKEN_SECRET must be at least 32 bytes', $error);
    }

    public function testTheStartStopsWithoutTheProvidersSecret(): void
    {
        self::assertSame(
            [1, "MOCK_WEBHOOK_SECRET is empty. Copy .env.example to .env and fill it in. The API won't start.\n"],
            self::check(Http::TEST_SECRET, 'http://localhost:8080', ['MOCK_WEBHOOK_SECRET' => '']),
        );
        self::assertSame(
            [1, "STRIPE_SECRET_KEY must be a sandbox key. The API won't start.\n"],
            self::check(Http::TEST_SECRET, 'http://localhost:8080', [
                'PAYMENT_PROVIDER' => 'stripe',
                'STRIPE_SECRET_KEY' => 'sk_live_' . 'one',
                'STRIPE_WEBHOOK_SECRET' => 'whsec_' . 'two',
            ]),
        );
    }

    public function testTheRateLimitsStayOnForTheShopsDatabase(): void
    {
        $line = "RATE_LIMITS=off only works with DB_NAME=tracexact_test. The API won't start.\n";
        $check = static fn(string $value, string $database): array => self::check(
            Http::TEST_SECRET,
            'http://localhost:8080',
            ['RATE_LIMITS' => $value, 'DB_NAME' => $database],
        );

        self::assertSame([1, $line], $check('off', 'tracexact'));
        self::assertSame([1, $line], $check('off', ''));
        self::assertSame([0, ''], $check('off', 'tracexact_test'));
        self::assertSame([0, ''], $check('on', 'tracexact'));
        self::assertSame([0, ''], $check('', 'tracexact'));
        self::assertSame([1, "RATE_LIMITS must be on or off. The API won't start.\n"], $check('0', 'tracexact_test'));
    }

    public function testABadMailSettingStopsTheStart(): void
    {
        $check = static fn(string $name, string $value): array => self::check(
            Http::TEST_SECRET,
            'http://localhost:8080',
            [$name => $value],
        );

        foreach (['0', '65536', '25 ', 'smtp', '-1'] as $port) {
            self::assertSame(
                [1, "MAIL_PORT must be a port number. The API won't start.\n"],
                $check('MAIL_PORT', $port),
            );
        }

        self::assertSame([0, ''], $check('MAIL_PORT', '65535'));
        self::assertSame([1, "MAIL_FROM must be an email. The API won't start.\n"], $check('MAIL_FROM', 'the shop'));
        self::assertSame(
            [1, "MAIL_HOST is empty. Copy .env.example to .env and fill it in. The API won't start.\n"],
            $check('MAIL_HOST', ''),
        );
    }

    /**
     * @param array<string, string> $more
     * @return array{int, string} It holds the exit code and what the script wrote to stderr.
     */
    private static function check(string $secret, string $origin, array $more = []): array
    {
        $environment = getenv();
        $environment['TOKEN_SECRET'] = $secret;
        $environment['APP_ORIGIN'] = $origin;
        $environment = $more + $environment;

        $process = proc_open(
            [PHP_BINARY, dirname(__DIR__, 2) . '/bin/check-settings.php'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            null,
            $environment,
        );
        self::assertIsResource($process);

        stream_get_contents($pipes[1]);
        $error = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $error];
    }
}
