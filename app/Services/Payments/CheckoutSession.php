<?php

namespace App\Services\Payments;

final readonly class CheckoutSession
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public string $id,
        public string $url,
        public array $payload = [],
    ) {}
}
