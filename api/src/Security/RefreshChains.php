<?php

declare(strict_types=1);

namespace TraceXact\Security;

use SensitiveParameter;
use TraceXact\Data\Connection;
use TraceXact\Data\Deadlocks;
use TraceXact\Data\RefreshTokens;
use TraceXact\Ids\UuidV7;
use TraceXact\Time\Clock;

/**
 * This class hands out refresh tokens in chains. Each sign in starts a chain.
 *
 * A token works once. Using it gives the next token in its chain. A page load can cut a refresh off
 * before its answer arrives. The next load then sends the used token again. A used token that comes
 * back within 10 seconds of its use gets a new token. Nothing else ends then. The browser may keep
 * either answer. A refresh with an unused token ends the chain's unused tokens made more than 10
 * seconds before it. A used token that comes back later ends the whole chain. An ended token that
 * comes back ends the whole chain too. Only each token's SHA-256 hash is stored.
 *
 * A swap or an end that MySQL stops for a deadlock runs again from the start.
 */
final readonly class RefreshChains
{
    public const LIFETIME_SECONDS = 2_592_000;

    /** A used token that comes back within this many seconds of its use gets a new token. */
    public const REUSE_SECONDS = 10;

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
     * This method swaps a token for the next one in its chain.
     */
    public function rotate(#[SensitiveParameter] string $token): ?Rotation
    {
        if (preg_match(self::SHAPE, $token) !== 1) {
            return null;
        }

        return Deadlocks::retry(fn(): ?Rotation => $this->db->transaction(function () use ($token): ?Rotation {
            $row = $this->tokens->lockByHash(self::hash($token));
            // A request that waited for the lock reads the time after it.
            $now = $this->clock->now();

            if ($row === null || $row->expiresAt <= $now) {
                return null;
            }

            if ($row->revokedAt !== null) {
                $this->tokens->revokeFamily($row->familyId, $now);

                return null;
            }

            $window = $now->modify('-' . self::REUSE_SECONDS . ' seconds');

            if ($row->usedAt !== null) {
                if ($row->usedAt < $window) {
                    // This late it may be a copy. Nobody can tell which copy is the user's.
                    $this->tokens->revokeFamily($row->familyId, $now);

                    return null;
                }

                // The answer to its first use may never have reached the browser.
                return new Rotation($row->userId, $this->add($row->userId, $row->familyId));
            }

            $this->tokens->markUsed($row->id, $now);
            // A browser that still holds one of these ends the whole chain when it sends it.
            $this->tokens->revokeUnusedBefore($row->familyId, $window, $now);

            return new Rotation($row->userId, $this->add($row->userId, $row->familyId));
        }));
    }

    /**
     * This method ends the token's chain when the token belongs to this user. Anything else changes
     * nothing.
     */
    public function end(#[SensitiveParameter] string $token, string $userId): void
    {
        if (preg_match(self::SHAPE, $token) !== 1) {
            return;
        }

        Deadlocks::retry(fn() => $this->db->transaction(function () use ($token, $userId): void {
            $row = $this->tokens->lockByHash(self::hash($token));

            if ($row !== null && hash_equals($row->userId, $userId)) {
                $this->tokens->revokeFamily($row->familyId, $this->clock->now());
            }
        }));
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
