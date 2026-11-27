<?php

namespace App\Services\Payments;

final class PayoutResult
{
    /**
     * @param  array<string, mixed>  $payload
     */
    private function __construct(
        public readonly string $status,
        public readonly ?string $gatewayId = null,
        public readonly ?string $failureReason = null,
        public readonly array $payload = [],
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function paid(?string $gatewayId = null, array $payload = []): self
    {
        return new self('paid', $gatewayId, null, $payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function pending(?string $gatewayId = null, array $payload = []): self
    {
        return new self('pending', $gatewayId, null, $payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function failed(string $reason, ?string $gatewayId = null, array $payload = []): self
    {
        return new self('failed', $gatewayId, $reason, $payload);
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isFailed(): bool
    {
        return $this->status === 'failed';
    }
}
