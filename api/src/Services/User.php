<?php

declare(strict_types=1);

namespace TraceXact\Services;

use DateTimeImmutable;
use TraceXact\Ids\UuidV7;

/**
 * This is one account as the database holds it. A role only ever comes from here.
 */
final readonly class User
{
    public const CUSTOMER = 'customer';
    public const STAFF = 'staff';
    public const ADMIN = 'admin';

    public function __construct(
        public string $id,
        public string $email,
        public string $name,
        public string $role,
        public ?DateTimeImmutable $passwordChangedAt = null,
    ) {}

    /**
     * @return array{id: string, email: string, name: string, role: string}
     */
    public function toArray(): array
    {
        return [
            'id' => UuidV7::toText($this->id),
            'email' => $this->email,
            'name' => $this->name,
            'role' => $this->role,
        ];
    }
}
