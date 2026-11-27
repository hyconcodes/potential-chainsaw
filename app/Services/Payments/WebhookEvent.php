<?php

namespace App\Services\Payments;

final readonly class WebhookEvent
{
    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public string $id,
        public string $type,
        public array $data,
        public array $payload = [],
    ) {}
}
