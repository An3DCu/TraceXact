<?php

declare(strict_types=1);

namespace TraceXact\Security;

use SensitiveParameter;
use TraceXact\Config\Base64Key;
use TraceXact\Config\Environment;

/**
 * This is the key that signs access tokens. It comes only from TOKEN_SECRET. It has no default.
 */
final readonly class SigningSecret
{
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
        return new self(Base64Key::decode('TOKEN_SECRET', $value));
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
