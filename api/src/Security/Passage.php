<?php

declare(strict_types=1);

namespace TraceXact\Security;

use TraceXact\Services\User;

/**
 * This is the gate's answer. A request either goes through or gets a status to refuse with.
 */
final readonly class Passage
{
    private function __construct(
        public ?int $refusal,
        public ?User $user,
    ) {}

    public static function refuse(int $status): self
    {
        return new self($status, null);
    }

    /**
     * @param ?User $user It's null on an open route.
     */
    public static function through(?User $user): self
    {
        return new self(null, $user);
    }
}
