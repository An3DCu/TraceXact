<?php

declare(strict_types=1);

namespace TraceXact\Config;

use SensitiveParameter;

/**
 * This class holds which provider takes the payments and that provider's secrets. The other
 * provider's secrets are never read.
 */
final readonly class PaymentSettings
{
    public const MOCK = 'mock';
    public const STRIPE = 'stripe';

    private function __construct(
        public string $provider,
        #[SensitiveParameter]
        public string $webhookSecret,
        #[SensitiveParameter]
        public string $stripeKey = '',
    ) {}

    public static function fromEnvironment(): self
    {
        return match (Environment::optional('PAYMENT_PROVIDER', self::MOCK)) {
            self::MOCK => self::mock(Environment::required('MOCK_WEBHOOK_SECRET')),
            self::STRIPE => self::stripe(
                Environment::required('STRIPE_SECRET_KEY'),
                Environment::required('STRIPE_WEBHOOK_SECRET'),
            ),
            default => throw new ConfigError('PAYMENT_PROVIDER must be mock or stripe.'),
        };
    }

    public static function mock(#[SensitiveParameter] string $secret): self
    {
        return new self(self::MOCK, Base64Key::decode('MOCK_WEBHOOK_SECRET', $secret));
    }

    /**
     * A live key would charge money. Only a sandbox's keys pass.
     */
    public static function stripe(
        #[SensitiveParameter]
        string $key,
        #[SensitiveParameter]
        string $webhookSecret,
    ): self {
        if (preg_match('/^(sk|rk|rkcs)_test_[A-Za-z0-9_]+$/D', $key) !== 1) {
            throw new ConfigError('STRIPE_SECRET_KEY must be a sandbox key.');
        }

        if (preg_match('/^whsec_[A-Za-z0-9+\/=]+$/D', $webhookSecret) !== 1) {
            throw new ConfigError('STRIPE_WEBHOOK_SECRET must start with whsec_.');
        }

        return new self(self::STRIPE, $webhookSecret, $key);
    }

    /**
     * The secrets never show when the object is dumped.
     *
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['provider' => $this->provider, 'webhookSecret' => '(hidden)', 'stripeKey' => '(hidden)'];
    }
}
