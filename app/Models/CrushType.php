<?php

namespace App\Models;

use Database\Factories\CrushTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name',
    'emoji',
    'price_coins',
    'recipient_coins',
    'decline_placeholder',
    'decline_suggestions',
    'is_active',
    'sort_order',
])]
class CrushType extends Model
{
    /** @use HasFactory<CrushTypeFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_coins' => 'integer',
            'recipient_coins' => 'integer',
            'decline_suggestions' => 'array',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @param  Builder<CrushType>  $query
     * @return Builder<CrushType>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function platformCoins(): int
    {
        return max(0, $this->price_coins - $this->recipient_coins);
    }

    /**
     * @return HasMany<Crush, $this>
     */
    public function crushes(): HasMany
    {
        return $this->hasMany(Crush::class);
    }
}
