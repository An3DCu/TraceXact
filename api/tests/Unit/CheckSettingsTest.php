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
