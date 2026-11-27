<?php

namespace App\Services\Payments;

final readonly class PaymentResult
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public bool $succeeded,
        public ?int $amountKobo = null,
        public ?string $gatewayId = null,
        public ?string $failureReason = null,
        public bool $expired = false,
        public bool $pending = false,
        public array $payload = [],
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function succeeded(int $amountKobo, ?string $gatewayId = null, array $payload = []): self
    {
        return new self(
            succeeded: true,
            amountKobo: $amountKobo,
            gatewayId: $gatewayId,
            payload: $payload,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function pending(?string $gatewayId = null, array $payload = []): self
    {
        return new self(
            succeeded: false,
            gatewayId: $gatewayId,
            pending: true,
            payload: $payload,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function failed(
        string $reason,
        ?string $gatewayId = null,
        array $payload = [],
        bool $expired = false,
    ): self {
        return new self(
            succeeded: false,
            gatewayId: $gatewayId,
            failureReason: $reason,
            expired: $expired,
            payload: $payload,
        );
    }
}
