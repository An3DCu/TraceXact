<?php

declare(strict_types=1);

namespace TraceXact\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use TraceXact\Config\ConfigError;
use TraceXact\Config\PaymentSettings;
use TraceXact\Tests\Support\Http;

final class PaymentSettingsTest extends TestCase
{
    private const NAMES = ['PAYMENT_PROVIDER', 'MOCK_WEBHOOK_SECRET', 'STRIPE_SECRET_KEY', 'STRIPE_WEBHOOK_SECRET'];

    /** @var array<string, string|false> */
    private array $saved = [];

    protected function setUp(): void
    {
        foreach (self::NAMES as $name) {
            $this->saved[$name] = getenv($name);
            putenv($name);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->saved as $name => $value) {
            putenv($value === false ? $name : "{$name}={$value}");
        }
    }

    public function testTheMockIsTheDefault(): void
    {
        putenv('MOCK_WEBHOOK_SECRET=' . Http::MOCK_SECRET);

        $settings = PaymentSettings::fromEnvironment();

        self::assertSame(['mock', str_repeat("\x01", 32)], [$settings->provider, $settings->webhookSecret]);
    }

    public function testStripeNeedsNoMockSecret(): void
    {
        self::set(['stripe', '', 'rk_test_' . 'one', 'whsec_' . 'two']);

        $settings = PaymentSettings::fromEnvironment();

        self::assertSame(['stripe', 'rk_test_one'], [$settings->provider, $settings->stripeKey]);
    }

    public function testEveryKindOfSandboxKeyPasses(): void
    {
        // The Stripe CLI's own sandboxes give keys of the third kind.
        foreach (['sk_test_', 'rk_test_', 'rkcs_test_'] as $start) {
            self::assertSame($start . 'one', PaymentSettings::stripe($start . 'one', 'whsec_' . 'two')->stripeKey);
        }
    }

    /**
     * @return iterable<string, array{list<string>, string}>
     */
    public static function wrong(): iterable
    {
        $empty = ' is empty. Copy .env.example to .env and fill it in.';
        yield 'another provider' => [['paypal', '', '', ''], 'PAYMENT_PROVIDER must be mock or stripe.'];
        yield 'no mock secret' => [['mock', '', '', ''], 'MOCK_WEBHOOK_SECRET' . $empty];
        yield 'not Base64' => [['mock', '***', '', ''], "MOCK_WEBHOOK_SECRET isn't valid Base64."];
        yield 'a short secret' => [
            ['mock', base64_encode(str_repeat('a', 31)), '', ''],
            'MOCK_WEBHOOK_SECRET must be at least 32 bytes in Base64.',
        ];
        yield 'no Stripe key' => [['stripe', '', '', 'whsec_' . 'two'], 'STRIPE_SECRET_KEY' . $empty];
        yield 'no Stripe secret' => [['stripe', '', 'sk_test_' . 'one', ''], 'STRIPE_WEBHOOK_SECRET' . $empty];
        yield 'a live key' => [
            ['stripe', '', 'sk_live_' . 'one', 'whsec_' . 'two'],
            'STRIPE_SECRET_KEY must be a sandbox key.',
        ];
        yield 'a live restricted key' => [
            ['stripe', '', 'rk_live_' . 'one', 'whsec_' . 'two'],
            'STRIPE_SECRET_KEY must be a sandbox key.',
        ];
        yield 'a live key of the third kind' => [
            ['stripe', '', 'rkcs_live_' . 'one', 'whsec_' . 'two'],
            'STRIPE_SECRET_KEY must be a sandbox key.',
        ];
        yield 'a publishable key' => [
            ['stripe', '', 'pk_test_' . 'one', 'whsec_' . 'two'],
            'STRIPE_SECRET_KEY must be a sandbox key.',
        ];
        yield 'a key as the secret' => [
            ['stripe', '', 'sk_test_' . 'one', 'sk_test_' . 'one'],
            'STRIPE_WEBHOOK_SECRET must start with whsec_.',
        ];
    }

    /**
     * @param list<string> $values
     */
    #[DataProvider('wrong')]
    public function testAWrongSettingGetsItsLine(array $values, string $line): void
    {
        self::set($values);
        $this->expectExceptionObject(new ConfigError($line));

        PaymentSettings::fromEnvironment();
    }

    public function testADumpHidesTheSecrets(): void
    {
        $dump = print_r(PaymentSettings::stripe('sk_test_' . 'one', 'whsec_' . 'two'), true);

        self::assertStringNotContainsString('_one', $dump);
        self::assertStringNotContainsString('_two', $dump);
    }

    /**
     * @param list<string> $values
     */
    private static function set(array $values): void
    {
        foreach (self::NAMES as $place => $name) {
            putenv("{$name}={$values[$place]}");
        }
    }
}
