<?php

declare(strict_types=1);

namespace TraceXact\Security;

use DomainException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use InvalidArgumentException;
use TraceXact\Ids\UuidV7;
use TraceXact\Time\Clock;
use TypeError;
use UnexpectedValueException;

/**
 * This class signs and checks the 15-minute access tokens. A token names the user's id and
 * nothing else about them.
 */
final readonly class AccessTokens
{
    public const LIFETIME_SECONDS = 900;
    public const ISSUER = 'tracexact';

    private const ALGORITHM = 'HS256';

    public function __construct(
        private SigningSecret $secret,
        private Clock $clock,
    ) {}

    public function issue(string $userId): string
    {
        $now = $this->clock->now()->getTimestamp();

        return JWT::encode([
            'iss' => self::ISSUER,
            'sub' => UuidV7::toText($userId),
            'iat' => $now,
            'exp' => $now + self::LIFETIME_SECONDS,
        ], $this->secret->bytes(), self::ALGORITHM);
    }

    /**
     * @return ?string It's the user's id as 16 bytes. Null means the token doesn't hold.
     */
    public function userId(string $token): ?string
    {
        // The library reads the time and the leeway from two static fields.
        JWT::$timestamp = $this->clock->now()->getTimestamp();
        JWT::$leeway = 0;

        try {
            $claims = JWT::decode($token, new Key($this->secret->bytes(), self::ALGORITHM));
        } catch (UnexpectedValueException|DomainException|InvalidArgumentException|TypeError) {
            return null;
        } finally {
            JWT::$timestamp = null;
        }

        $subject = $claims->sub ?? null;

        if (
            ($claims->iss ?? null) !== self::ISSUER
            || !is_int($claims->iat ?? null)
            || !is_int($claims->exp ?? null)
            || !is_string($subject)
        ) {
            return null;
        }

        try {
            return UuidV7::fromText($subject);
        } catch (InvalidArgumentException) {
            return null;
        }
    }
}
