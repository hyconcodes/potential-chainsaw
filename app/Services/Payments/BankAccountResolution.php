<?php

namespace App\Services\Payments;

final class BankAccountResolution
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly bool $resolved,
        public readonly ?string $accountName = null,
        public readonly ?string $message = null,
        public readonly array $payload = [],
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function resolved(string $accountName, array $payload = []): self
    {
        return new self(true, $accountName, null, $payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function failed(?string $message = null, array $payload = []): self
    {
        return new self(false, null, $message, $payload);
    }
}
