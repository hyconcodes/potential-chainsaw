<?php

namespace App\Models;

use App\Enums\WithdrawalStatus;
use Database\Factories\WithdrawalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'bank_account_id',
    'reference',
    'coins',
    'fee_coins',
    'net_coins',
    'amount_kobo',
    'status',
    'attempts',
    'gateway_reference',
    'gateway_payload',
    'failure_reason',
    'processed_at',
])]
class Withdrawal extends Model
{
    /** @use HasFactory<WithdrawalFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'coins' => 'integer',
            'fee_coins' => 'integer',
            'net_coins' => 'integer',
            'amount_kobo' => 'integer',
            'status' => WithdrawalStatus::class,
            'attempts' => 'integer',
            'gateway_payload' => 'array',
            'processed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<BankAccount, $this>
     */
    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    public function isPending(): bool
    {
        return $this->status->isPending();
    }

    public function isPaid(): bool
    {
        return $this->status->isPaid();
    }

    public function isFailed(): bool
    {
        return $this->status->isFailed();
    }

    /**
     * A new gateway reference is used for every payout attempt so a retry is
     * not answered from the gateway's idempotency cache.
     */
    public function payoutReference(): string
    {
        return $this->reference.'-r'.max(1, $this->attempts);
    }
}
