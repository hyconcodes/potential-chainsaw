<?php

namespace App\Services\Payments;

final class PayoutDestination
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly string $id,
        public readonly string $status,
        public readonly bool $isUsable,
        public readonly array $payload = [],
    ) {}
}
