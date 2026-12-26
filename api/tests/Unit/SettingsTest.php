<?php

declare(strict_types=1);

namespace TraceXact\Tests\Unit;

use PHPUnit\Framework\TestCase;
use TraceXact\App;
use TraceXact\Config\ConfigError;
use TraceXact\Config\DatabaseSettings;
use TraceXact\Config\Settings;
use TraceXact\Tests\Support\Http;

final class SettingsTest extends TestCase
{
    /** @var array<string, string|false> */
    private array $saved = [];

    protected function setUp(): void
    {
        $names = ['DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASSWORD', 'TOKEN_SECRET', 'APP_DEBUG', 'APP_ORIGIN'];
        $names[] = 'RATE_LIMITS';

        foreach ($names as $name) {
            $this->saved[$name] = getenv($name);
        }

        putenv('DB_HOST=db');
        putenv('DB_PORT=3306');
        putenv('DB_USER=tracexact');
        putenv('DB_PASSWORD=pw');
    }

    protected function tearDown(): void
    {
        foreach ($this->saved as $name => $value) {
            putenv($value === false ? $name : "{$name}={$value}");
        }
    }

    public function testAnEmptyPasswordIsNamed(): void
    {
        putenv('DB_PASSWORD=');

        $this->expectExceptionObject(
            new ConfigError('DB_PASSWORD is empty. Copy .env.example to .env and fill it in.'),
        );
        DatabaseSettings::fromEnvironment();
    }

    public function testAPortMustBeANumber(): void
    {
        putenv('DB_PORT=abc');

        $this->expectExceptionObject(new ConfigError('DB_PORT must be a port number.'));
        DatabaseSettings::fromEnvironment();
    }

    public function testAShortSecretGetsABare500(): void
    {
        $value = base64_encode('too short');
        putenv("TOKEN_SECRET={$value}");
        $log = (string) tempnam(sys_get_temp_dir(), 'log');
        $previousLog = (string) ini_get('error_log');
        ini_set('error_log', $log);
        Http::setServer('GET', '/api/health');

        ob_start();

        try {
            App::run();
            $body = (string) ob_get_contents();
        } finally {
            ob_end_clean();
            ini_set('error_log', $previousLog);
        }

        self::assertSame(
            ['type' => 'about:blank', 'title' => 'Something went wrong on our side.', 'status' => 500],
            json_decode($body, true),
        );
        self::assertStringNotContainsString($value, $body);
        self::assertStringContainsString('TOKEN_SECRET must be at least 32 bytes', (string) file_get_contents($log));
        unlink($log);
    }

    public function testARequestStopsWhenTheLimitsAreOffOnTheShopsDatabase(): void
    {
        putenv('RATE_LIMITS=off');
        self::assertFalse(Settings::fromEnvironment()->rateLimits);

        putenv('DB_NAME=tracexact');
        $this->expectExceptionObject(
            new ConfigError('RATE_LIMITS=off only works with DB_NAME=tracexact_test.'),
        );
        Settings::fromEnvironment();
    }

    public function testTheShopAddressIsASchemeAndAHost(): void
    {
        putenv('TOKEN_SECRET=' . Http::TEST_SECRET);

        foreach (['localhost:8080', 'http://localhost:8080/', 'ftp://localhost', 'http://local host'] as $origin) {
            putenv("APP_ORIGIN={$origin}");

            try {
                Settings::fromEnvironment();
                self::fail("{$origin} was taken as the shop's address.");
            } catch (ConfigError $e) {
                self::assertSame(
                    'APP_ORIGIN must be a scheme and a host. An example is http://localhost:8080.',
                    $e->getMessage(),
                );
            }
        }
    }

    public function testCookiesAreSecureOnlyOverHttps(): void
    {
        putenv('TOKEN_SECRET=' . Http::TEST_SECRET);

        putenv('APP_ORIGIN=http://localhost:8080');
        self::assertFalse(Settings::fromEnvironment()->secureCookies());

        putenv('APP_ORIGIN=https://shop.example');
        self::assertTrue(Settings::fromEnvironment()->secureCookies());
    }
}
