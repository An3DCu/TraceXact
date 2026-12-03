<?php

declare(strict_types=1);

namespace TraceXact\Security;

use SensitiveParameter;
use TraceXact\Data\Connection;
use TraceXact\Data\RefreshTokens;
use TraceXact\Ids\UuidV7;
use TraceXact\Time\Clock;

/**
 * Hands out refresh tokens in chains. Each sign in starts a chain.
 *
 * A token works once. Using it gives the next token in its chain. A used token that comes back
 * ends the whole chain. Only each token's SHA-256 hash is stored.
 */
final readonly class RefreshChains
{
    public const LIFETIME_SECONDS = 2_592_000;

    /** A token is 32 random bytes in Base64url without padding. */
    private const SHAPE = '/^[A-Za-z0-9_-]{43}$/D';

    public function __construct(
        private Connection $db,
        private RefreshTokens $tokens,
        private Clock $clock,
    ) {}

    public function start(string $userId): string
    {
        return $this->add($userId, UuidV7::generate());
    }

    /**
     * Swaps a token for the next one in its chain.
     */
    public function rotate(#[SensitiveParameter] string $token): ?Rotation
    {
        if (preg_match(self::SHAPE, $token) !== 1) {
            return null;
        }

        return $this->db->transaction(function () use ($token): ?Rotation {
            $now = $this->clock->now();
            $row = $this->tokens->lockByHash(self::hash($token));

            if ($row === null || $row->revokedAt !== null || $row->expiresAt <= $now) {
                return null;
            }

            if ($row->usedAt !== null) {
                // Someone kept a copy of this token. Nobody can tell which copy is the user's.
                $this->tokens->revokeFamily($row->familyId, $now);

                return null;
            }

            $this->tokens->markUsed($row->id, $now);

            return new Rotation($row->userId, $this->add($row->userId, $row->familyId));
        });
    }

    /**
     * Ends the token's chain when the token belongs to this user. Anything else changes nothing.
     */
    public function end(#[SensitiveParameter] string $token, string $userId): void
    {
        if (preg_match(self::SHAPE, $token) !== 1) {
            return;
        }

        $this->db->transaction(function () use ($token, $userId): void {
            $row = $this->tokens->lockByHash(self::hash($token));

            if ($row !== null && hash_equals($row->userId, $userId)) {
                $this->tokens->revokeFamily($row->familyId, $this->clock->now());
            }
        });
    }

    public static function hash(#[SensitiveParameter] string $token): string
    {
        return hash('sha256', $token, true);
    }

    private function add(string $userId, string $familyId): string
    {
        $now = $this->clock->now();
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');

        $this->tokens->insert(
            UuidV7::generate(),
            $userId,
            $familyId,
            self::hash($token),
            $now,
            $now->modify('+' . self::LIFETIME_SECONDS . ' seconds'),
        );

        return $token;
    }
}
