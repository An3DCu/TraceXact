<?php

declare(strict_types=1);

namespace TraceXact\Services;

/**
 * This class holds a delivery address and phone after the rules have cleaned them up.
 */
final readonly class Address
{
    public function __construct(
        public string $name,
        public string $street,
        public string $postalCode,
        public string $city,
        public string $country,
        public string $phone,
    ) {}
}
