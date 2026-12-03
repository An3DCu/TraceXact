<?php

declare(strict_types=1);

namespace TraceXact\Security;

use SensitiveParameter;

/**
 * A refresh gives this back. It names whose chain it was and holds the chain's next token.
 */
final readonly class Rotation
{
    public function __construct(
        public string $userId,
        #[SensitiveParameter]
        public string $token,
    ) {}
}
