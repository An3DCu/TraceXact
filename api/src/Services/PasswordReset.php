<?php

declare(strict_types=1);

namespace TraceXact\Services;

use SensitiveParameter;
use TraceXact\Data\Connection;
use TraceXact\Data\Deadlocks;
use TraceXact\Data\PasswordResets;
use TraceXact\Data\RefreshTokens;
use TraceXact\Data\Users;
use TraceXact\Mail\Letters;
use TraceXact\Mail\Mailer;
use TraceXact\Mail\MailFailed;
use TraceXact\Security\Passwords;
use TraceXact\Security\RandomToken;
use TraceXact\Time\Clock;

/**
 * This class lets a person set a new password with a link from a mail. The link works once for 60
 * minutes.
 */
final readonly class PasswordReset
{
    public const LIFETIME_SECONDS = 3_600;

    public function __construct(
        private Connection $db,
        private Users $users,
        private PasswordResets $resets,
        private RefreshTokens $tokens,
        private Mailer $mailer,
        private Letters $letters,
        private Clock $clock,
    ) {}

    /**
     * This method mails a link to the account with this email. An unknown email gets nothing.
     */
    public function mailLink(#[SensitiveParameter] string $email): void
    {
        $user = $this->users->findWithHash($email)['user'] ?? null;

        if ($user === null) {
            return;
        }

        $token = RandomToken::make();
        $expiresAt = $this->clock->now()->modify('+' . self::LIFETIME_SECONDS . ' seconds');

        try {
            $this->mailer->send($this->letters->newPassword($user->email, $token));
        } catch (MailFailed $e) {
            // An older link in the person's inbox still works then.
            error_log('A reset mail failed. ' . $e->getMessage());

            return;
        }

        Deadlocks::retry(fn() => $this->resets->replace($user->id, RandomToken::hash($token), $expiresAt));
    }

    /**
     * This method sets the new password and ends every sign-in of the account.
     *
     * @return ?string It's the account's email. Null means the link doesn't work. Nothing changed then.
     */
    public function setPassword(#[SensitiveParameter] string $token, #[SensitiveParameter] string $password): ?string
    {
        if (!RandomToken::hasShape($token)) {
            return null;
        }

        // The hash comes before the transaction. No row stays locked while it runs.
        $hash = Passwords::hash($password);

        return Deadlocks::retry(fn(): ?string => $this->db->transaction(function () use ($token, $hash): ?string {
            $userId = $this->resets->take(RandomToken::hash($token), $this->clock->now());

            if ($userId === null) {
                return null;
            }

            $this->tokens->revokeUser($userId, $this->clock->now());
            // A refresh that got through a moment ago made its access token before this time.
            $this->users->setPassword($userId, $hash, $this->clock->now());

            return $this->users->find($userId)?->email;
        }));
    }
}
