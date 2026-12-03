<?php

declare(strict_types=1);

namespace TraceXact\Security;

use SensitiveParameter;
use TraceXact\Config\ConfigError;
use TraceXact\Config\Environment;

/**
 * This is the key that signs access tokens. It comes only from TOKEN_SECRET and has no default.
 */
final readonly class SigningSecret
{
    public const MIN_BYTES = 32;

    private function __construct(
        #[SensitiveParameter]
        private string $bytes,
    ) {}

    public static function fromEnvironment(): self
    {
        return self::fromBase64(Environment::required('TOKEN_SECRET'));
    }

    public static function fromBase64(#[SensitiveParameter] string $value): self
    {
        $bytes = base64_decode($value, true);

        if ($bytes === false) {
            throw new ConfigError("TOKEN_SECRET isn't valid Base64.");
        }

        if (strlen($bytes) < self::MIN_BYTES) {
            throw new ConfigError('TOKEN_SECRET must be at least 32 bytes in Base64.');
        }

        return new self($bytes);
    }

    public function bytes(): string
    {
        return $this->bytes;
    }

    /**
     * The secret never shows when the object is dumped.
     *
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['bytes' => '(hidden)'];
    }
}
