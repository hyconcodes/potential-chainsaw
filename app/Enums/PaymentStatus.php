<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Pending = 'pending';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Succeeded => 'Paid',
            self::Failed => 'Failed',
            self::Expired => 'Expired',
        };
    }

    public function isPending(): bool
    {
        return $this === self::Pending;
    }

    public function isSuccessful(): bool
    {
        return $this === self::Succeeded;
    }
}
