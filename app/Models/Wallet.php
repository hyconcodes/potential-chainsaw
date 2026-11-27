<?php

namespace App\Models;

use App\Enums\WalletBucket;
use Database\Factories\WalletFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['user_id', 'slug', 'purchased_balance', 'earned_balance'])]
class Wallet extends Model
{
    /** @use HasFactory<WalletFactory> */
    use HasFactory;

    /**
     * The slug reserved for the platform's system wallet.
     */
    public const PLATFORM_SLUG = 'platform';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'purchased_balance' => 'integer',
            'earned_balance' => 'integer',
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
     * @return HasMany<WalletEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(WalletEntry::class);
    }

    public function balance(WalletBucket $bucket): int
    {
        return (int) $this->getAttribute($bucket->column());
    }

    public function total(): int
    {
        return $this->purchased_balance + $this->earned_balance;
    }

    public function isPlatform(): bool
    {
        return $this->slug === self::PLATFORM_SLUG;
    }

    /**
     * @param  Builder<Wallet>  $query
     * @return Builder<Wallet>
     */
    public function scopePlatform(Builder $query): Builder
    {
        return $query->where('slug', self::PLATFORM_SLUG);
    }
}
