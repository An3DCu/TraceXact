<?php

declare(strict_types=1);

namespace TraceXact\Security;

use DateTimeImmutable;
use DomainException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use InvalidArgumentException;
use TraceXact\Data\Times;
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

    /**
     * @param ?DateTimeImmutable $at Null stands for now. A sign-in passes the time it began. A
     * password that changes while it runs then ends its token too.
     */
    public function issue(string $userId, ?DateTimeImmutable $at = null): string
    {
        $at ??= $this->clock->now();

        return JWT::encode([
            'iss' => self::ISSUER,
            'sub' => UuidV7::toText($userId),
            // A whole second can't say whether the token or the new password came first.
            'iat' => Times::toMilliseconds($at) / 1000,
            'exp' => $at->getTimestamp() + self::LIFETIME_SECONDS,
        ], $this->secret->bytes(), self::ALGORITHM);
    }

    /**
     * @return ?TokenClaims Null means the token doesn't hold.
     */
    public function read(string $token): ?TokenClaims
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
        $issuedAt = $claims->iat ?? null;

        if (
            ($claims->iss ?? null) !== self::ISSUER
            || (!is_int($issuedAt) && !is_float($issuedAt))
            || !is_int($claims->exp ?? null)
            || !is_string($subject)
        ) {
            return null;
        }

        try {
            return new TokenClaims(UuidV7::fromText($subject), (int) round($issuedAt * 1000));
        } catch (InvalidArgumentException) {
            return null;
        }
    }
}
