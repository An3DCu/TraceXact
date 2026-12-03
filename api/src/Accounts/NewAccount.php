<?php

declare(strict_types=1);

namespace TraceXact\Accounts;

use SensitiveParameter;

/**
 * These are the fields of a new account after the rules have cleaned them up.
 */
final readonly class NewAccount
{
    public function __construct(
        public string $email,
        #[SensitiveParameter]
        public string $password,
        public string $name,
    ) {}

    /**
     * The password never shows when the object is dumped.
     *
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['email' => $this->email, 'password' => '(hidden)', 'name' => $this->name];
    }
}
