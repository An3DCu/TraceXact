<?php

declare(strict_types=1);

namespace TraceXact\Accounts;

use SensitiveParameter;
use TraceXact\Data\Users;
use TraceXact\Ids\UuidV7;
use TraceXact\Security\Passwords;

/**
 * Makes accounts and checks passwords at log in.
 */
final readonly class Accounts
{
    public function __construct(
        private Users $users,
    ) {}

    /**
     * The role comes from the caller's code. No request field can set it.
     *
     * @throws EmailTaken
     */
    public function create(NewAccount $account, string $role): User
    {
        // The hash comes first. A taken email then takes as long to answer as a free one.
        $hash = Passwords::hash($account->password);
        $user = new User(UuidV7::generate(), $account->email, $account->name, $role);
        $this->users->insert($user, $hash);

        return $user;
    }

    /**
     * @return ?User Null for a wrong password and for an unknown email alike.
     */
    public function logIn(string $email, #[SensitiveParameter] string $password): ?User
    {
        // A password longer than any account's is wrong without a hash.
        if (mb_strlen($password) > AccountRules::PASSWORD_MAX) {
            return null;
        }

        $found = $this->users->findWithHash($email);

        return Passwords::verify($password, $found['hash'] ?? null) ? $found['user'] ?? null : null;
    }
}
