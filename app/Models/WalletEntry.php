<?php

namespace App\Models;

use App\Enums\WalletBucket;
use App\Enums\WalletEntryType;
use Database\Factories\WalletEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

#[Fillable([
    'wallet_id',
    'bucket',
    'amount',
    'type',
    'counterparty_wallet_id',
    'reference_type',
    'reference_id',
    'idempotency_key',
    'balances_after',
    'meta',
])]
class WalletEntry extends Model
{
    /** @use HasFactory<WalletEntryFactory> */
    use HasFactory;

    /**
     * Ledger rows are append-only, so there is no updated_at column.
     */
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Wallet entries are immutable and cannot be updated.');
        });

        static::deleting(function (): void {
            throw new LogicException('Wallet entries are immutable and cannot be deleted.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'bucket' => WalletBucket::class,
            'type' => WalletEntryType::class,
            'amount' => 'integer',
            'balances_after' => 'array',
            'meta' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Wallet, $this>
     */
    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    /**
     * @return BelongsTo<Wallet, $this>
     */
    public function counterpartyWallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class, 'counterparty_wallet_id');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function reference(): MorphTo
    {
        return $this->morphTo();
    }
}
