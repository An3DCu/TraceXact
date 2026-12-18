<?php

declare(strict_types=1);

namespace TraceXact\Services;

use SensitiveParameter;
use TraceXact\Data\Connection;
use TraceXact\Data\Users;
use TraceXact\Ids\UuidV7;
use TraceXact\Security\Passwords;
use TraceXact\Security\RefreshChains;

/**
 * This class makes accounts. It checks passwords at log in.
 */
final readonly class Accounts
{
    public function __construct(
        private Connection $db,
        private Users $users,
        private RefreshChains $chains,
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
     * This method makes a customer's account. It starts the account's first chain. Either both are
     * stored or neither.
     *
     * @throws EmailTaken
     */
    public function register(NewAccount $account): Registration
    {
        // The hash comes before the transaction. No row stays locked while it runs.
        $hash = Passwords::hash($account->password);
        $user = new User(UuidV7::generate(), $account->email, $account->name, User::CUSTOMER);

        return $this->db->transaction(function () use ($user, $hash): Registration {
            $this->users->insert($user, $hash);

            return new Registration($user, $this->chains->start($user->id));
        });
    }

    /**
     * @return ?User It's null for a wrong password and for an unknown email alike.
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
