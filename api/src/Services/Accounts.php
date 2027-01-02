<?php

declare(strict_types=1);

namespace TraceXact\Services;

use SensitiveParameter;
use TraceXact\Data\Connection;
use TraceXact\Data\Deadlocks;
use TraceXact\Data\Users;
use TraceXact\Ids\UuidV7;
use TraceXact\Security\Passwords;
use TraceXact\Security\RefreshChains;

/**
 * This class makes accounts. It checks passwords at log in and starts a sign-in's chain. It
 * moves people on and off the staff.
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
     * @return list<User> They're sorted by name and then by email.
     */
    public function staff(): array
    {
        return $this->users->staff();
    }

    /**
     * This method takes a person off the staff. The account becomes a customer's.
     *
     * @param string $id It holds 16 bytes.
     * @return bool False means the id isn't a staff account's.
     */
    public function removeFromStaff(string $id): bool
    {
        return $this->users->takeOffStaff($id);
    }

    /**
     * This method brings a person back to the staff. The transaction keeps a removal out until the
     * account is read.
     *
     * @throws CantComeBack
     */
    public function bringBack(string $email): User
    {
        $id = ($this->users->findWithHash($email)['user'] ?? null)?->id;

        if ($id === null) {
            throw new CantComeBack(isOnStaff: false);
        }

        return $this->db->transaction(function () use ($id): User {
            $isBack = $this->users->putBackOnStaff($id);
            $user = $this->users->find($id);

            if (!$isBack || $user === null) {
                throw new CantComeBack(isOnStaff: $user?->role === User::STAFF);
            }

            return $user;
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

    /**
     * This method starts the chain of a sign-in. The password can change between its check and this.
     *
     * @param User $user It's the account as the password's check read it.
     * @return ?string Null means the password changed or the account is gone.
     */
    public function startChain(User $user): ?string
    {
        return Deadlocks::retry(fn(): ?string => $this->db->transaction(function () use ($user): ?string {
            $now = $this->users->lock($user->id);

            // The times are two objects. == compares the moments.
            return $now !== null && $now->passwordChangedAt == $user->passwordChangedAt
                ? $this->chains->start($user->id)
                : null;
        }));
    }
}
